<?php
// Listing packages for owners, brokers and builders (client's price list, Dec 2026).
// Broker prices and validity are the ones in his Terms and Refund policy (29 Dec 2026).
//
// The defaults below can be changed without code: the admin (Admin → Packages &
// Price) or the Claude connector saves auricity_packages; saved values override
// these field by field, and packages with a new id are added to them.
// Ids start with the group ("broker_..."); the "_free" ones are the base that
// everybody starts with and falls back to, so they stay free and visible.
//
// A paid package is given by an online payment (payments.php, off until the admin
// switches it on) or by the admin by hand (broker → broker record "package"/
// "packageExpiry", owner listing → listing "listingPackage", builder → project
// "builderPackage"/"packageExpiry").
declare(strict_types=1);

const PACKAGE_DEFAULTS = [
  'paymentsEnabled' => false,
  'paymentNote' => 'Online payment abhi available nahi hai. Ye package lene ke liye Auricity team se WhatsApp par baat karein.',
  'owner' => [
    // Owner packages are per listing.
    ['id' => 'owner_free', 'name' => 'Free', 'price' => 0, 'days' => 30, 'images' => 5, 'video' => false, 'premiumBadge' => false, 'whatsappEnquiry' => true],
    ['id' => 'owner_premium', 'name' => 'Premium', 'price' => 299, 'days' => 90, 'images' => 10, 'video' => true, 'premiumBadge' => true, 'whatsappEnquiry' => true],
  ],
  'broker' => [
    ['id' => 'broker_free', 'name' => 'Free', 'price' => 0, 'days' => 30, 'listings' => 2, 'images' => 5, 'featured' => 0, 'video' => false,
      'profile' => 'Broker profile', 'enquiry' => 'Call / WhatsApp enquiry', 'dashboard' => false, 'verifiedBadge' => false, 'leadHistory' => false, 'performanceReport' => false],
    ['id' => 'broker_professional', 'name' => 'Professional', 'price' => 2999, 'days' => 180, 'listings' => 10, 'images' => 10, 'featured' => 2, 'video' => true,
      'profile' => 'Broker profile', 'enquiry' => 'WhatsApp enquiry', 'dashboard' => true, 'verifiedBadge' => false, 'leadHistory' => false, 'performanceReport' => false],
    ['id' => 'broker_enterprise', 'name' => 'Enterprise', 'price' => 5999, 'days' => 365, 'listings' => 25, 'images' => 15, 'featured' => 5, 'video' => true,
      'profile' => 'Broker profile with verified badge', 'enquiry' => 'Enquiry dashboard management', 'dashboard' => true, 'verifiedBadge' => true, 'leadHistory' => true, 'performanceReport' => true],
  ],
  'builder' => [
    ['id' => 'builder_free', 'name' => 'Free', 'price' => 0, 'days' => 30, 'projects' => 1, 'images' => 5, 'video' => true, 'reel' => true, 'brochure' => true, 'projectPage' => true,
      'featured' => false, 'homepageBannerDays' => 0, 'socialPostsPerMonth' => 0, 'enquiryDashboard' => true],
    ['id' => 'builder_basic', 'name' => 'Basic', 'price' => 2999, 'days' => 90, 'projects' => 1, 'images' => 5, 'video' => true, 'reel' => true, 'brochure' => true, 'projectPage' => true,
      'featured' => false, 'homepageBannerDays' => 0, 'socialPostsPerMonth' => 0, 'enquiryDashboard' => true],
    ['id' => 'builder_silver', 'name' => 'Silver', 'price' => 6999, 'days' => 180, 'projects' => 2, 'images' => 10, 'video' => true, 'reel' => true, 'brochure' => true, 'projectPage' => true,
      'featured' => true, 'homepageBannerDays' => 15, 'socialPostsPerMonth' => 1, 'enquiryDashboard' => true],
    ['id' => 'builder_gold', 'name' => 'Gold', 'price' => 14999, 'days' => 365, 'projects' => 3, 'images' => 15, 'video' => true, 'reel' => true, 'brochure' => true, 'projectPage' => true,
      'featured' => true, 'homepageBannerDays' => 30, 'socialPostsPerMonth' => 3, 'enquiryDashboard' => true],
    ['id' => 'builder_platinum', 'name' => 'Platinum', 'price' => 24999, 'days' => 365, 'projects' => 5, 'images' => 20, 'video' => true, 'reel' => true, 'brochure' => true, 'projectPage' => true,
      'featured' => true, 'homepageBannerDays' => 90, 'socialPostsPerMonth' => 5, 'enquiryDashboard' => true],
  ],
];

const PACKAGE_GROUPS = ['owner', 'broker', 'builder'];
/** Every package also has these: not on sale any more, a small label, extra lines for the price list. */
const PACKAGE_COMMON = ['hidden' => false, 'tag' => '', 'points' => []];
const PACKAGE_RANGE = ['price' => [1, 500000], 'days' => [1, 3650], 'images' => [1, 50], 'listings' => [1, 1000], 'featured' => [0, 1000], 'projects' => [1, 1000],
  'homepageBannerDays' => [0, 3650], 'socialPostsPerMonth' => [0, 1000]];
const PACKAGE_NAMES = ['price' => 'Price', 'days' => 'Validity (din)', 'images' => 'Photos', 'listings' => 'Listings', 'featured' => 'Featured listings', 'projects' => 'Projects',
  'homepageBannerDays' => 'Homepage banner ke din', 'socialPostsPerMonth' => 'Social media posts'];
const PACKAGE_MAX = 20;   // per group
class PackageStop extends RuntimeException {}

function package_is_free(string $id): bool { return substr($id, -5) === '_free'; }
function package_blank(string $group, string $id): array { return array_merge(PACKAGE_DEFAULTS[$group][0], ['id' => $id, 'name' => ''], PACKAGE_COMMON); }

/** The price list for a saved auricity_packages value. Tolerates anything a restore or an old version left there. */
function packages_build($saved): array {
  $all = PACKAGE_DEFAULTS;
  if (is_object($saved) && is_scalar($saved->paymentNote ?? null)) $all['paymentNote'] = (string)$saved->paymentNote;   // paymentsEnabled is decided in payments.php
  foreach (PACKAGE_GROUPS as $group) {
    $list = [];
    foreach ($all[$group] as $p) $list[$p['id']] = $p + PACKAGE_COMMON;
    foreach (is_object($saved) && is_array($saved->$group ?? null) ? $saved->$group : [] as $o) {
      $id = is_object($o) && is_string($o->id ?? null) ? $o->id : '';
      if (!isset($list[$id])) {
        if (!preg_match("/^{$group}_[a-z0-9_]{1,30}$/", $id)) continue;
        $list[$id] = package_blank($group, $id);
      }
      foreach (get_object_vars($o) as $k => $v) {
        $p = &$list[$id];
        if ($k === 'id' || !array_key_exists($k, $p) || (package_is_free($id) && ($k === 'price' || $k === 'hidden'))) { unset($p); continue; }   // only known fields
        if (is_bool($p[$k])) $p[$k] = (bool)$v;
        elseif (is_int($p[$k])) $p[$k] = is_numeric($v) ? max(0, (int)$v) : $p[$k];
        elseif (is_array($p[$k])) $p[$k] = array_values(array_filter(is_array($v) ? $v : [], 'is_string'));
        elseif (is_string($v)) $p[$k] = mb_substr($v, 0, 200);
        unset($p);
      }
    }
    $order = is_object($saved) ? get($saved, 'order', $group) : null;
    $place = array_flip(array_filter(is_array($order) ? $order : [], 'is_string'));
    $n = 1000; $rank = [];
    foreach ($list as $id => $_) $rank[$id] = $place[$id] ?? $n++;
    uksort($list, fn($x, $y) => $rank[$x] <=> $rank[$y]);
    $all[$group] = array_values($list);
  }
  return $all;
}

/** All packages, also the ones that are not on sale any more ("hidden"). */
function packages_all(bool $fresh = false): array {
  static $all = null;
  if ($all !== null && !$fresh) return $all;
  try { $saved = doc_get('auricity_packages'); } catch (Throwable $e) { $saved = MISSING; }
  return $all = packages_build($saved);
}

function package_find(string $group, ?string $id, ?array $all = null): ?array {
  foreach (($all ?? packages_all())[$group] ?? [] as $p) if ($p['id'] === $id) return $p;
  return null;
}
function package_get(string $group, ?string $id): array { return package_find($group, $id) ?? package_find($group, "{$group}_free"); }

/** True when an ISO date is set and already in the past. */
function is_past($iso): bool {
  return is_string($iso) && $iso !== '' && ($t = strtotime($iso)) && $t < time();
}

function iso_in_days(int $days): string { return gmdate('Y-m-d\TH:i:s.000\Z', time() + $days * 86400); }

/** A broker's current package (falls back to Free once a paid package has run out). */
function broker_package_for(string $brokerId): array {
  foreach (records_list('auricity_broker_applications_v1') as $r) {
    if ($r['id'] !== $brokerId) continue;
    $id = (string)(get($r['value'], 'package') ?? 'broker_free');
    if ($id !== 'broker_free' && is_past(get($r['value'], 'packageExpiry'))) $id = 'broker_free';
    return package_with_terms('broker', package_get('broker', $id), $brokerId);
  }
  return package_get('broker', 'broker_free');
}

/** Listing is still running (not expired, not sold). */
function listing_active($v): bool {
  return !is_past(get($v, 'expiresAt')) && get($v, 'status') !== 'Sold';
}

function has_video($v): bool {
  foreach (['videoUrl', 'shortsUrl'] as $f) if (trim((string)(get($v, $f) ?? '')) !== '') return true;
  return false;
}

function images_of($v): array { $i = get($v, 'images'); return is_array($i) ? $i : []; }

/** Apply an owner listing package to a new or edited listing. Returns an error text or null. */
function owner_listing_rules(object $item, array $pkg): ?string {
  if (count(images_of($item)) > $pkg['images']) return "{$pkg['name']} listing mein {$pkg['images']} photos tak lag sakti hain. Kuch photos hata kar dobara try karein.";
  if (!$pkg['video']) { unset($item->videoUrl, $item->shortsUrl); }
  return null;
}

function broker_account(string $brokerId) {
  foreach (records_list('auricity_broker_applications_v1') as $r) if ($r['id'] === $brokerId) return $r['value'];
  return null;
}

/** New listing from a broker: package, expiry, video and featured limits. */
function broker_listing_prepare(object $v, string $brokerId): object {
  $pkg = broker_package_for($brokerId);
  $o = with($v, ['brokerId' => $brokerId, 'listingPackage' => $pkg['id']]);
  $paidUntil = (string)(get(broker_account($brokerId), 'packageExpiry') ?? '');
  $o->expiresAt = ($pkg['id'] !== 'broker_free' && $paidUntil !== '') ? $paidUntil : iso_in_days($pkg['days']);
  if (!$pkg['video']) unset($o->videoUrl, $o->shortsUrl);
  if (get($o, 'featured')) {
    $featured = 0;
    foreach (records_list('auricity_properties') as $r) {
      if (get($r['value'], 'brokerId') === $brokerId && get($r['value'], 'featured') && listing_active($r['value'])) $featured++;
    }
    if ($featured >= $pkg['featured']) $o->featured = false;
  }
  return $o;
}

/** New listing from a website owner: Free package; the 30 days start when the admin approves it. */
function owner_listing_prepare(object $o): object {
  $pkg = package_get('owner', 'owner_free');
  $o->listingPackage = $pkg['id'];
  unset($o->expiresAt);
  if (!$pkg['video']) unset($o->videoUrl, $o->shortsUrl);
  return $o;
}

/** Owner/broker edits their own listing: package fields stay, photo and video limits apply. */
function listing_owner_update($existing, object $o): object {
  foreach (['listingPackage', 'expiresAt', 'approvedAt', 'packageRef'] as $f) {
    if (is_object($existing) && property_exists($existing, $f)) $o->$f = $existing->$f; else unset($o->$f);
  }
  $pk = (string)(get($o, 'listingPackage') ?? '');
  if ($pk === '') return $o;   // listing from before packages: no limits
  $pkg = strpos($pk, 'broker_') === 0 ? broker_package_for((string)get($o, 'brokerId')) : package_with_terms('owner', package_get('owner', $pk), id_of($o));
  $imgs = images_of($o);
  if (count($imgs) > $pkg['images']) $o->images = array_slice($imgs, 0, $pkg['images']);
  if (!$pkg['video']) unset($o->videoUrl, $o->shortsUrl);
  return $o;
}

/**
 * Admin saved a listing: when an owner listing is approved, or its package is
 * changed, its validity starts now (unless the admin typed a new end date).
 */
function property_admin_hook($prev, object $next): object {
  $pk = (string)(get($next, 'listingPackage') ?? '');
  if (strpos($pk, 'owner_') !== 0) return $next;
  $pkg = package_get('owner', $pk);
  $approved = (get($next, 'approvalStatus') ?? 'approved') === 'approved';
  $approvedNow = $approved && (!$prev || (get($prev, 'approvalStatus') ?? 'approved') !== 'approved');
  $pkgChanged = $prev && (string)(get($prev, 'listingPackage') ?? '') !== $pk;
  $expiryEdited = $prev && get($prev, 'expiresAt') !== get($next, 'expiresAt');
  if ($approved && ($approvedNow || $pkgChanged || !get($next, 'expiresAt')) && !$expiryEdited) {
    $next->expiresAt = iso_in_days($pkg['days']);
    $next->approvedAt = $next->approvedAt ?? now_iso();
  }
  return $next;
}

/** Admin changed a broker's package: fill in the end date if none was given. Returns true when listings need syncing. */
function broker_admin_hook($prev, object $next): bool {
  $pk = (string)(get($next, 'package') ?? '');
  if ($pk === '') return false;
  $changed = !$prev || (string)(get($prev, 'package') ?? '') !== $pk || get($prev, 'packageExpiry') !== get($next, 'packageExpiry');
  if (!$changed) return false;
  if ($pk !== 'broker_free' && (!$prev || get($prev, 'package') !== $pk) && get($prev, 'packageExpiry') === get($next, 'packageExpiry')) {
    $next->packageExpiry = iso_in_days(package_get('broker', $pk)['days']);
  }
  if ($pk === 'broker_free') unset($next->packageExpiry);
  $next->packageSetAt = now_iso();
  return true;
}

/** Give a broker's package listings the broker's current package and end date. */
function broker_package_sync(string $brokerId): int {
  $pkg = broker_package_for($brokerId);
  $until = (string)(get(broker_account($brokerId), 'packageExpiry') ?? '');
  $ups = [];
  foreach (records_list('auricity_properties') as $r) {
    $v = $r['value'];
    if (get($v, 'brokerId') !== $brokerId || strpos((string)(get($v, 'listingPackage') ?? ''), 'broker_') !== 0) continue;
    $o = clone $v;
    $o->listingPackage = $pkg['id'];
    if ($pkg['id'] !== 'broker_free' && $until !== '') $o->expiresAt = $until;
    if (enc($o) !== enc($v)) $ups[] = ['id' => $r['id'], 'value' => $o];
  }
  if ($ups) records_upsert('auricity_properties', $ups);
  return count($ups);
}

// ---------------------------------------------------------------------------
// Limits that somebody already has
// ---------------------------------------------------------------------------
// When the admin lowers a limit (say 10 listings → 5), the people who have that
// package keep the old limit until their package ends. Kept in the private document
// _package_terms: { "broker:<broker id>" | "owner:<listing id>": [{pkg, until, limits}] }.
const PACKAGE_TERMS_KEY = '_package_terms';
const PACKAGE_TERM_FIELDS = ['broker' => ['listings', 'images', 'featured', 'video'], 'owner' => ['images', 'video', 'premiumBadge']];

function package_terms(bool $fresh = false): object {
  static $t = null;
  if ($t === null || $fresh) { try { $t = doc_get(PACKAGE_TERMS_KEY); } catch (Throwable $e) { $t = null; } if (!is_object($t)) $t = new stdClass(); }
  return $t;
}
/** The package with every limit at least as good as what this broker / listing got it with. */
function package_with_terms(string $group, array $pkg, string $who): array {
  foreach (package_terms()->{"$group:$who"} ?? [] as $t) {
    if (($t->pkg ?? '') !== $pkg['id'] || is_past($t->until ?? null)) continue;
    foreach (PACKAGE_TERM_FIELDS[$group] as $f) if (isset($t->limits->$f)) $pkg[$f] = is_bool($pkg[$f]) ? $pkg[$f] || $t->limits->$f : max($pkg[$f], (int)$t->limits->$f);
  }
  return $pkg;
}
function package_is_lower(string $group, array $new, array $old): bool {
  foreach (PACKAGE_TERM_FIELDS[$group] ?? [] as $f) if ((int)$new[$f] < (int)$old[$f]) return true;
  return false;
}
/** @param array $keep list of [group, who, package as it was, until] */
function package_terms_add(array $keep): void {
  if (!$keep) return;
  $doc = clone package_terms(true);
  foreach (get_object_vars($doc) as $k => $list) {   // tidy up what has run out
    $list = array_values(array_filter(is_array($list) ? $list : [], fn($t) => !is_past($t->until ?? null)));
    if ($list) $doc->$k = $list; else unset($doc->$k);
  }
  foreach ($keep as [$group, $who, $pkg, $until]) {
    $limits = array_intersect_key($pkg, array_flip(PACKAGE_TERM_FIELDS[$group]));
    $doc->{"$group:$who"} = array_merge($doc->{"$group:$who"} ?? [], [(object)['pkg' => $pkg['id'], 'until' => $until, 'limits' => (object)$limits]]);
  }
  doc_set(PACKAGE_TERMS_KEY, $doc);
  package_terms(true);
}
/** Limits went down: note the old ones for everybody who has the package now. */
function package_terms_stamp(array $old, array $new): void {
  $lower = [];
  foreach (['owner', 'broker'] as $g) foreach ($old[$g] as $p) if ($p['id'] !== 'broker_free' && ($n = package_find($g, $p['id'], $new)) && package_is_lower($g, $n, $p)) $lower[$p['id']] = $p;
  if (!$lower) return;
  $keep = [];
  foreach ([['broker', 'auricity_broker_applications_v1', 'package', 'packageExpiry'], ['owner', 'auricity_properties', 'listingPackage', 'expiresAt']] as [$g, $key, $field, $end]) {
    foreach (records_list($key) as $r) {
      $pkg = $lower[(string)get($r['value'], $field)] ?? null;
      $until = get($r['value'], $end);
      if (!$pkg || is_past($until)) continue;
      // Not started yet (a listing waiting for approval): its days begin later.
      $keep[] = [$g, $r['id'], $pkg, is_string($until) && $until !== '' ? $until : iso_in_days($pkg['days'] + 90)];
    }
  }
  package_terms_add($keep);
}

// ---------------------------------------------------------------------------
// Changing the price list (Admin → Packages & Price, and the connector)
// ---------------------------------------------------------------------------
/** One new value for a package, checked. */
function package_value(array $pkg, string $k, $v) {
  if ($k === 'id' || !array_key_exists($k, $pkg)) throw new PackageStop("\"$k\" is package mein nahi hota (not a field of {$pkg['id']}).");
  if (package_is_free($pkg['id']) && in_array($k, ['price', 'hidden'], true)) {
    if ($v != $pkg[$k]) throw new PackageStop('Free package hamesha free aur chalu rehta hai: naye log isi se shuru karte hain. Baaki sab badal sakte hain.');
    return $pkg[$k];
  }
  if (is_bool($pkg[$k])) { if (!is_bool($v)) throw new PackageStop("$k: haan ya na bhejein (true / false)."); return $v; }
  if (is_int($pkg[$k])) {
    [$min, $max] = PACKAGE_RANGE[$k]; $name = PACKAGE_NAMES[$k];
    if (is_string($v)) $v = trim($v);
    if (!is_numeric($v) || (float)$v !== floor((float)$v)) throw new PackageStop("$name poora number hona chahiye.");
    if ($v < $min || $v > $max) throw new PackageStop("$name $min se " . number_format($max) . ' ke beech hona chahiye.');
    return (int)$v;
  }
  if (is_array($pkg[$k])) {
    if (!is_array($v)) throw new PackageStop("$k: lines ki list bhejein.");
    $v = array_values(array_filter(array_map(fn($x) => is_scalar($x) ? clean_text($x, 120) : '', $v), fn($x) => $x !== ''));
    if (count($v) > 12) throw new PackageStop('Extra lines 12 tak ho sakti hain.');
    return $v;
  }
  if (!is_scalar($v)) throw new PackageStop("$k: text bhejein.");
  return clean_text(preg_replace('/\s+/u', ' ', (string)$v), $k === 'name' ? 40 : ($k === 'tag' ? 30 : 80));
}

/** Writes checked fields into the saved document. $new = the package does not exist yet. */
function package_put(object $doc, string $group, string $id, object $fields, bool $new = false): void {
  $list = packages_build($doc)[$group] ?? [];
  $pkg = $new ? package_blank($group, $id) : package_find($group, $id, [$group => $list]);
  if (!$pkg) throw new PackageStop("Package \"$id\" nahi mila (unknown package).");
  if ($new && count($list) >= PACKAGE_MAX) throw new PackageStop('Ek group mein ' . PACKAGE_MAX . ' package tak ban sakte hain.');
  $set = [];
  foreach (get_object_vars($fields) as $k => $v) if ($k !== 'id') $set[$k] = package_value($pkg, (string)$k, $v);
  $next = array_merge($pkg, $set);
  if (mb_strlen($next['name']) < 2) throw new PackageStop('Package ka naam bharein.');
  if ($new && $next['price'] < 1) throw new PackageStop('Package ka price bharein.');
  foreach ($list as $p) if ($p['id'] !== $id && mb_strtolower($p['name']) === mb_strtolower($next['name'])) throw new PackageStop("\"{$p['name']}\" naam ka package pehle se hai. Alag naam rakhein.");
  $saved = is_array($doc->$group ?? null) ? $doc->$group : [];
  $at = null;
  foreach ($saved as $i => $o) if (is_object($o) && ($o->id ?? null) === $id) $at = $i;
  $entry = $at === null ? (object)['id' => $id] : clone $saved[$at];
  foreach ($set as $k => $v) $entry->$k = $v;
  if ($at === null) $saved[] = $entry; else $saved[$at] = $entry;
  $doc->$group = array_values($saved);
}
function package_new_id(string $group): string { return $group . '_c' . bin2hex(random_bytes(5)); }
function package_group(string $id): string { return in_array($g = explode('_', $id)[0], PACKAGE_GROUPS, true) ? $g : ''; }

/** Run a change on the saved document while it is locked; all of it is saved, or nothing. */
function packages_edit(callable $fn): void {
  $pdo = pay_db();   // also makes the payment tables, which can't happen inside the transaction
  $pdo->beginTransaction();
  try {
    $st = $pdo->prepare('SELECT v FROM auricity_kv WHERE k = ? FOR UPDATE');
    $st->execute(['auricity_packages']);
    $v = $st->fetchColumn();
    $doc = $v === false ? null : dec((string)$v);
    if (!is_object($doc)) $doc = new stdClass();
    $old = packages_build($doc);
    $fn($doc);
    doc_set('auricity_packages', $doc);
    package_terms_stamp($old, packages_build($doc));
    $pdo->commit();
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PackageStop) fail(400, $e->getMessage());
    throw $e;
  }
  packages_all(true);
}

/** How many people have each package now, and how many payments were made for it. */
function packages_usage(): array {
  $now = []; $ever = [];
  foreach ([['auricity_broker_applications_v1', 'package', 'packageExpiry'], ['auricity_properties', 'listingPackage', 'expiresAt'], ['auricity_projects', 'builderPackage', 'packageExpiry']] as [$key, $field, $end])
    foreach (records_list($key) as $r) {
      $id = (string)(get($r['value'], $field) ?? '');
      if ($id === '' || ($key === 'auricity_properties' && strpos($id, 'owner_') !== 0)) continue;   // a broker's listings count once, as the broker
      $ever[$id] = ($ever[$id] ?? 0) + 1;
      if (!is_past(get($r['value'], $end)) && get($r['value'], 'status') !== 'Sold') $now[$id] = ($now[$id] ?? 0) + 1;
    }
  foreach (pay_db()->query('SELECT package_id, COUNT(*) n FROM auricity_payments GROUP BY package_id')->fetchAll() as $r) $ever[$r['package_id']] = ($ever[$r['package_id']] ?? 0) + (int)$r['n'];
  return [$now, $ever];
}
function package_is_custom(string $id): bool { return !in_array($id, array_column(PACKAGE_DEFAULTS[package_group($id)] ?? [], 'id'), true); }

function packages_admin_state(): array {
  [$now, $ever] = packages_usage();
  $out = [];
  foreach (PACKAGE_GROUPS as $g) $out[$g] = array_map(fn($p) => $p + ['holders' => $now[$p['id']] ?? 0, 'canDelete' => package_is_custom($p['id']) && empty($ever[$p['id']])], packages_all()[$g]);
  return $out + ['paymentNote' => packages_all()['paymentNote'], 'gstRate' => pay_gst_rate()];
}

/** Admin only: GET /packages/admin, PUT /packages {changes, order, paymentNote}, POST /packages {group, package}, DELETE /packages/{id} */
function route_packages_admin(string $method, array $seg): void {
  require_admin();
  $n = count($seg); $extra = [];
  if ($method === 'GET' && $n === 2 && $seg[1] === 'admin') { /* just the list */ }
  elseif ($method === 'PUT' && $n === 1) {
    $b = body();
    packages_edit(function (object $doc) use ($b): void {
      foreach (is_array($b->changes ?? null) ? $b->changes : [] as $c) {
        $id = is_object($c) ? (string)($c->id ?? '') : '';
        if (!($g = package_group($id))) throw new PackageStop('Package nahi mila.');
        package_put($doc, $g, $id, $c);
      }
      foreach (is_object($b->order ?? null) ? get_object_vars($b->order) : [] as $g => $ids) {
        if (!in_array($g, PACKAGE_GROUPS, true) || !is_array($ids)) continue;
        $order = is_object($doc->order ?? null) ? $doc->order : new stdClass();
        $order->$g = array_values(array_intersect(array_unique(array_filter($ids, 'is_string')), array_column(packages_build($doc)[$g], 'id')));
        $doc->order = $order;
      }
      if (property_exists($b, 'paymentNote')) {
        $note = clean_text($b->paymentNote, 300);
        if ($note === '') throw new PackageStop('Payment band hone par dikhne wala message khaali nahi ho sakta.');
        $doc->paymentNote = $note;
      }
    });
  } elseif ($method === 'POST' && $n === 1) {
    $b = body(); $g = (string)($b->group ?? ''); $f = $b->package ?? null;
    if (!in_array($g, PACKAGE_GROUPS, true) || !is_object($f)) fail(400, 'Package ki details bharein.');
    $id = package_new_id($g);
    packages_edit(fn(object $doc) => package_put($doc, $g, $id, $f, true));
    $extra = ['id' => $id];
  } elseif ($method === 'DELETE' && $n === 2) {
    $id = $seg[1];
    if (!($g = package_group($id)) || !package_find($g, $id)) fail(404, 'Package nahi mila.');
    if (!package_is_custom($id)) fail(409, 'Ye shuru se bana package hai, delete nahi hota. Ise "Band karein" se website se hata sakte hain.');
    packages_edit(function (object $doc) use ($g, $id): void {
      if (!empty(packages_usage()[1][$id])) throw new PackageStop('Ye package kisi ne liya hua hai, isliye delete nahi hota. Ise "Band karein" se website se hata dein: jinke paas hai unka chalta rahega.');
      $doc->$g = array_values(array_filter(is_array($doc->$g ?? null) ? $doc->$g : [], fn($o) => !is_object($o) || ($o->id ?? null) !== $id));
    });
  } else fail(404, 'Not found');
  respond(200, ['value' => packages_admin_state()] + $extra);
}

/** GET /api/packages — public price list for the Packages page. Packages that are off sale go only to the admin. */
function route_packages(): void {
  $open = payments_open();
  $all = packages_all();
  $p = principal();
  // Owner listings with the Premium badge: by package, and single listings that got it before the badge was taken out.
  $badge = ['packages' => array_column(array_filter($all['owner'], fn($x) => $x['premiumBadge']), 'id'), 'listings' => []];
  foreach (get_object_vars(package_terms()) as $k => $list) if (strpos($k, 'owner:') === 0)
    foreach ($list as $t) if (!empty($t->limits->premiumBadge) && !is_past($t->until ?? null) && !in_array($t->pkg, $badge['packages'], true)) $badge['listings'][] = substr($k, 6);
  // What the signed-in person has, with their own limits (also when it is off sale now).
  $mine = [];
  if ($p['brokerId']) $mine['broker'] = broker_package_for($p['brokerId']);
  if ($p['userId']) {
    $ids = [];
    foreach (records_list('auricity_properties') as $r) if (get($r['value'], 'ownerUserId') === $p['userId']) $ids[(string)(get($r['value'], 'listingPackage') ?? '')] = true;
    $mine['owner'] = array_values(array_filter($all['owner'], fn($x) => isset($ids[$x['id']])));
  }
  if (!$p['admin']) foreach (PACKAGE_GROUPS as $g) $all[$g] = array_values(array_filter($all[$g], fn($x) => !$x['hidden']));
  respond(200, ['value' => ['paymentsEnabled' => $open, 'paymentTest' => $open && pay_mode() !== 'live', 'gstRate' => pay_gst_rate(), 'badge' => $badge, 'mine' => (object)$mine] + $all]);
}
