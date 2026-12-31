<?php
// Who may read / write each data key (same rules as the earlier Node server).
//  content  – site content: everyone reads, only admin writes
//  inbox    – visitor submissions: visitors may only ADD; admin reads all;
//             brokers / affiliates / owners see what belongs to them
//  accounts – broker / affiliate / user profiles; passwords never leave the server
declare(strict_types=1);

const PRIVATE_SETTING_FIELDS = ['adminPin', 'superAdminPin'];
const LOGIN_REQUIRED_MSG = 'Pehle login karein — Sign In / Register karke dobara try karein.';

function is_signed_in(array $p): bool { return (bool)($p['userId'] || $p['brokerId'] || $p['affiliateId']); }
function submitted_by($v, array $p): bool { return $p['userId'] && get($v, 'submittedByUserId') === $p['userId']; }

/** Shallow copy of an object with some fields replaced (null value = remove). */
function with($obj, array $fields): object {
  $o = is_object($obj) ? clone $obj : new stdClass();
  foreach ($fields as $k => $v) { if ($v === null) unset($o->$k); else $o->$k = $v; }
  return $o;
}

function property_owned_by($v, array $p): bool {
  return ($p['brokerId'] && (get($v, 'brokerId') === $p['brokerId'] || get($v, 'listedBy', 'id') === $p['brokerId']))
    || ($p['userId'] && get($v, 'ownerUserId') === $p['userId']);
}

function policies(): array {
  static $P = null;
  if ($P !== null) return $P;
  $P = [];
  foreach ([
    'auricity_offers', 'auricity_offer_categories', 'auricity_offers_page_config',
    'auricity_realtors', 'auricity_club_cards', 'auricity_cms_pages', 'auricity_home_page_config',
    'auricity_media_library', 'auricity_banner_ads', 'auricity_cms_blogs', 'auricity_training_blogs',
    'auricity_knowledge_hub_config', 'auricity_nav_config', 'auricity_contact_page_config',
    'auricity_custom_services', 'auricity_theme_config', 'auricity_packages',
  ] as $k) $P[$k] = ['kind' => 'content'];

  // Visitors get the price list from GET /api/packages, without packages that are off sale.
  $P['auricity_packages']['publicView'] = fn($v) => new stdClass();

  // Projects whose builder package has run out are hidden from visitors.
  $P['auricity_projects'] = ['kind' => 'content', 'publicFilter' => fn($v, $p) => !(get($v, 'builderPackage') && is_past(get($v, 'packageExpiry')))];

  // Blogs: drafts (published = false) and posts scheduled for later (publishAt in
  // the future) are only sent to the admin. Visitors get them once the time comes.
  foreach (['auricity_cms_blogs', 'auricity_training_blogs'] as $k) $P[$k] = ['kind' => 'content', 'publicFilter' => fn($v, $p) => blog_visible($v)];

  $P['auricity_settings'] = ['kind' => 'content', 'publicView' => function ($v) {
    if (!is_object($v)) return $v;
    $c = clone $v;
    foreach (PRIVATE_SETTING_FIELDS as $f) unset($c->$f);
    return $c;
  }];

  $P['auricity_properties'] = [
    'kind' => 'content',
    'stringFields' => ['title', 'description', 'locality', 'address', 'city', 'propertyType', 'listingType', 'priceDisplay'],
    'requiredFields' => ['title'],
    'arrayFields' => ['images', 'amenities'],
    'insertPerHour' => 10,
    'maxItemBytes' => 12 * 1024 * 1024,
    'canInsert' => fn($p) => true,
    'requiresLogin' => 'always',
    'ownerOf' => 'property_owned_by',
    // Package limits (see packages.php): active listings, photos per listing.
    'beforeInsert' => function ($item, array $existing, array $p, $settings) {
      if ($p['brokerId']) {
        $pkg = broker_package_for($p['brokerId']);
        $mine = array_filter($existing, fn($v) => get($v, 'brokerId') === $p['brokerId'] && listing_active($v));
        if (count($mine) >= $pkg['listings']) return "Aapke {$pkg['name']} package mein {$pkg['listings']} active listings tak lag sakti hain. Purani listing Sold/delete karein ya " . (payments_open() ? 'Packages page se package upgrade karein.' : 'package upgrade ke liye Auricity team se WhatsApp par baat karein.');
        if (count(images_of($item)) > $pkg['images']) return "Aapke {$pkg['name']} package mein ek property par {$pkg['images']} photos tak lag sakti hain.";
        return null;
      }
      if (!$p['userId']) return null;
      $limit = (int)(get($settings, 'freeListingLimit') ?? 2);
      $used = count(array_filter($existing, fn($v) => get($v, 'ownerUserId') === $p['userId'] && listing_active($v)));
      if ($used >= $limit) return "Aapki $limit free listings poori ho chuki hain. Aur property list karne ke liye Auricity team se WhatsApp par baat karein.";
      $pkg = package_get('owner', 'owner_free');
      if (count(images_of($item)) > $pkg['images']) return "Free listing mein {$pkg['images']} photos tak lag sakti hain.";
      return null;
    },
    // Expired package listings stay visible to their owner/broker only.
    'publicFilter' => fn($v, $p) => property_owned_by($v, $p)
      || (get($v, 'published') !== false && (get($v, 'approvalStatus') ?? 'approved') === 'approved' && !is_past(get($v, 'expiresAt'))),
    'prepareInsert' => function ($v, $p) {
      $base = with($v, ['createdAt' => get($v, 'createdAt') ?: now_iso(), 'listingPackage' => null, 'expiresAt' => null, 'approvedAt' => null, 'packageRef' => null]);
      if ($p['brokerId']) return broker_listing_prepare($base, $p['brokerId']);
      return owner_listing_prepare(with($base, ['ownerUserId' => $p['userId'], 'approvalStatus' => 'pending', 'published' => false, 'verified' => false, 'featured' => false, 'showOnHomepage' => false]));
    },
    'prepareOwnerUpdate' => function ($existing, $incoming, $p) {
      $o = clone $incoming;
      foreach (['brokerId', 'ownerUserId', 'published', 'showOnHomepage'] as $f) {
        if (property_exists($existing, $f)) $o->$f = $existing->$f; else unset($o->$f);
      }
      $o->verified = get($existing, 'verified') ?? false;
      $o->featured = get($existing, 'featured') ?? false;
      $o->approvalStatus = get($existing, 'approvalStatus') ?? get($incoming, 'approvalStatus');
      $o->updatedAt = now_iso();
      return listing_owner_update($existing, $o);
    },
  ];

  $P['auricity_leads'] = [
    'kind' => 'inbox',
    'stringFields' => ['name', 'phone', 'email', 'propertyTitle', 'preferredLocality', 'status', 'source', 'message'],
    'requiredFields' => ['name', 'phone'],
    'insertPerHour' => 20,
    'requiresLogin' => 'setting',
    'ownerOf' => fn($v, $p) => $p['brokerId'] && get($v, 'assignedBrokerId') === $p['brokerId'],
    'prepareInsert' => function ($v, $p) {
      if ($p['brokerId']) return with($v, ['assignedBrokerId' => get($v, 'assignedBrokerId') ?: $p['brokerId'], 'createdAt' => now_iso()]);
      return with($v, ['assignedBrokerId' => null, 'assignedBrokerName' => null, 'notes' => null, 'createdAt' => now_iso()]);
    },
    'prepareOwnerUpdate' => function ($existing, $incoming, $p) {
      $o = clone $existing;
      foreach (get_object_vars($incoming) as $k => $v) $o->$k = $v;
      $o->assignedBrokerId = $p['brokerId'];
      $o->updatedAt = now_iso();
      return $o;
    },
  ];

  $P['auricity_bookings'] = ['kind' => 'inbox', 'insertPerHour' => 20, 'requiresLogin' => 'setting',
    'stringFields' => ['serviceId', 'serviceTitle', 'userName', 'userPhone', 'locality', 'date', 'status'], 'requiredFields' => ['userName', 'userPhone']];
  $P['auricity_offer_claims'] = ['kind' => 'inbox', 'insertPerHour' => 20, 'requiresLogin' => 'setting',
    'stringFields' => ['offerId', 'name', 'email', 'phone', 'status'], 'requiredFields' => ['name', 'phone']];
  $P['auricity_offer_analytics'] = ['kind' => 'inbox', 'insertPerHour' => 300, 'maxItemBytes' => 2048, 'stringFields' => ['offerId', 'eventType', 'createdAt']];
  $P['auricity_service_provider_registrations'] = ['kind' => 'inbox', 'insertPerHour' => 10, 'maxItemBytes' => 4 * 1024 * 1024,
    'stringFields' => ['phone', 'status'], 'requiredFields' => ['phone']];
  $P['auricity_free_property_postings'] = ['kind' => 'inbox', 'insertPerHour' => 10, 'requiresLogin' => 'always'];
  $P['auricity_contact_messages'] = ['kind' => 'inbox', 'canInsert' => fn($p) => false];

  $P['auricity_broker_access_requests'] = [
    'kind' => 'inbox', 'insertPerHour' => 20,
    'canInsert' => fn($p) => (bool)$p['brokerId'],
    'ownerOf' => fn($v, $p) => $p['brokerId'] && get($v, 'brokerId') === $p['brokerId'],
    'prepareInsert' => fn($v, $p) => with($v, ['brokerId' => $p['brokerId'], 'status' => 'pending']),
  ];
  $P['auricity_broker_messages'] = [
    'kind' => 'inbox', 'insertPerHour' => 60,
    'canInsert' => fn($p) => (bool)$p['brokerId'],
    'ownerOf' => fn($v, $p) => $p['brokerId'] && get($v, 'brokerId') === $p['brokerId'],
    'prepareInsert' => fn($v, $p) => with($v, ['brokerId' => $p['brokerId']]),
    'prepareOwnerUpdate' => function ($existing, $incoming, $p) {
      $o = clone $existing;
      foreach (get_object_vars($incoming) as $k => $v) $o->$k = $v;
      $o->brokerId = get($existing, 'brokerId');
      return $o;
    },
  ];
  $P['auricity_affiliate_referrals_v1'] = [
    'kind' => 'inbox',
    'stringFields' => ['propertyTitle', 'propertyType', 'listingNature', 'locality', 'ownerName', 'ownerPhone', 'affiliateName', 'affiliatePhone', 'expectedPrice'],
    'requiredFields' => ['ownerPhone'],
    'insertPerHour' => 30,
    'canInsert' => fn($p) => (bool)$p['affiliateCode'],
    'ownerOf' => fn($v, $p) => $p['affiliateCode'] && get($v, 'affiliateId') === $p['affiliateCode'],
    'prepareInsert' => fn($v, $p) => with($v, ['affiliateId' => $p['affiliateCode'], 'dealStatus' => 'Open', 'payoutStatus' => 'Pending', 'submittedAt' => get($v, 'submittedAt') ?: now_iso()]),
    // Affiliates may edit their own referral but never the deal / payout fields.
    'prepareOwnerUpdate' => function ($existing, $incoming, $p) {
      $o = clone $incoming;
      foreach (['affiliateId', 'dealStatus', 'dealAmount', 'commissionReward', 'payoutStatus', 'payoutTxId', 'payoutDate', 'adminNotes'] as $f) {
        if (property_exists($existing, $f)) $o->$f = $existing->$f; else unset($o->$f);
      }
      return $o;
    },
  ];

  $P['auricity_broker_applications_v1'] = ['kind' => 'accounts', 'insertPerHour' => 5, 'maxItemBytes' => 6 * 1024 * 1024];
  $P['auricity_affiliate_applications_v1'] = ['kind' => 'accounts', 'insertPerHour' => 5, 'maxItemBytes' => 2 * 1024 * 1024];
  $P['auricity_account_registry'] = ['kind' => 'accounts', 'canInsert' => fn($p) => false];
  return $P;
}

function blog_visible($v): bool {
  if (get($v, 'published') === false) return false;
  $at = get($v, 'publishAt');
  if (is_string($at) && $at !== '' && ($t = strtotime($at)) && $t > time()) return false;
  return true;
}

function policy_for(string $key): ?array {
  if (!preg_match('/^auricity_[a-z0-9_]{1,80}$/', $key)) return null;
  return policies()[$key] ?? null;
}

function call_owner(array $policy, $v, array $p): bool {
  return isset($policy['ownerOf']) && (bool)($policy['ownerOf'])($v, $p);
}

/** Coerce a visitor-submitted item into a safe shape; null = reject. */
function sanitize_item(array $policy, $item): ?object {
  if (!is_object($item)) return null;
  $out = clone $item;
  $out->id = (string)$item->id;
  $strings = $policy['stringFields'] ?? [];
  foreach ($strings as $f) {
    $v = $out->$f ?? null;
    if ($v === null) $out->$f = '';
    elseif (is_string($v)) $out->$f = mb_substr($v, 0, 5000);
    elseif (is_scalar($v)) $out->$f = mb_substr(is_bool($v) ? ($v ? 'true' : 'false') : (string)$v, 0, 5000);
    else $out->$f = '';
  }
  if (in_array('status', $strings, true) && property_exists($out, 'status') && $out->status === '') $out->status = 'new';
  foreach ($policy['requiredFields'] ?? [] as $f) if (trim((string)($out->$f ?? '')) === '') return null;
  foreach ($policy['arrayFields'] ?? [] as $f) if (!is_array($out->$f ?? null)) $out->$f = [];
  return $out;
}
