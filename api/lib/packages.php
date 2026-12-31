<?php
// Listing packages for owners, brokers and builders (client's price list, Dec 2026).
// Broker prices and validity are the ones in his Terms and Refund policy (29 Dec 2026).
//
// The defaults below can be changed without code: the admin (or the Claude
// connector, section "packages") may save auricity_packages with the same
// shape; saved values override these field by field.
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

/** Packages with any saved overrides (auricity_packages) applied. */
function packages_all(): array {
  static $all = null;
  if ($all !== null) return $all;
  $all = PACKAGE_DEFAULTS;
  try { $saved = doc_get('auricity_packages'); } catch (Throwable $e) { $saved = MISSING; }
  if (is_object($saved)) {
    if (is_scalar($saved->paymentNote ?? null)) $all['paymentNote'] = $saved->paymentNote;   // paymentsEnabled is decided in payments.php
    foreach (['owner', 'broker', 'builder'] as $group) {
      $over = [];
      foreach ((is_array($saved->$group ?? null) ? $saved->$group : []) as $p) if (is_object($p) && isset($p->id)) $over[(string)$p->id] = $p;
      foreach ($all[$group] as $i => $p) {
        if (!isset($over[$p['id']])) continue;
        foreach (get_object_vars($over[$p['id']]) as $k => $v) {
          if ($k === 'id' || !array_key_exists($k, $p)) continue;   // only known fields
          if (is_bool($p[$k])) $all[$group][$i][$k] = (bool)$v;
          elseif (is_int($p[$k])) $all[$group][$i][$k] = max(0, (int)$v);
          elseif (is_string($v)) $all[$group][$i][$k] = mb_substr($v, 0, 200);
        }
      }
    }
  }
  return $all;
}

function package_get(string $group, ?string $id): array {
  $list = packages_all()[$group] ?? [];
  foreach ($list as $p) if ($p['id'] === $id) return $p;
  return $list[0];   // the free package
}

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
    return package_get('broker', $id);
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
  $pkg = strpos($pk, 'broker_') === 0 ? broker_package_for((string)get($o, 'brokerId')) : package_get('owner', $pk);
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

/** GET /api/packages — public price list for the Packages page. */
function route_packages(): void {
  $open = payments_open();
  respond(200, ['value' => ['paymentsEnabled' => $open, 'paymentTest' => $open && pay_mode() !== 'live'] + packages_all()]);
}
