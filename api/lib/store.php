<?php
// /api/store/*, accounts (register / login), contact messages, broker documents,
// admin backup / restore / reset, media uploads.
declare(strict_types=1);

const ACCOUNT_KEYS = [
  'broker' => 'auricity_broker_applications_v1',
  'affiliate' => 'auricity_affiliate_applications_v1',
  'user' => 'auricity_account_registry',
];
const PASSWORD_FIELDS = ['password', 'confirmPassword', 'passwordHash'];
const PROTECTED_PROFILE_FIELDS = ['id', 'status', 'package', 'packageExpiry', 'packageSetAt', 'packageRef', 'reviewedAt', 'reviewerNotes', 'adminNotes', 'applicationId', 'affiliateId', 'referralCode', 'rating', 'dealsClosed', 'rewards', 'clicks', 'referrals'];

function id_of($v): string {
  $id = get($v, 'id');
  return (is_string($id) || is_int($id) || is_float($id)) && (string)$id !== '' ? (string)$id : '';
}
function is_record_array($v): bool {
  if (!is_array($v)) return false;
  foreach ($v as $x) if (id_of($x) === '') return false;
  return true;
}
function kind_for_key(string $key): ?string {
  $k = array_search($key, ACCOUNT_KEYS, true);
  return $k === false ? null : $k;
}
function logins_of($v): array {
  $c = [get($v, 'personal', 'mobile'), get($v, 'personal', 'email'), get($v, 'basic', 'mobile'), get($v, 'basic', 'email'), get($v, 'mobile'), get($v, 'email'), get($v, 'phone')];
  $out = [];
  foreach ($c as $x) { $n = normalise_login($x); if (strlen($n) >= 5) $out[$n] = true; }
  // array keys that look like numbers become ints in PHP: cast back to strings
  return array_map('strval', array_keys($out));
}
function strip_secrets($v) {
  if (!is_object($v)) return $v;
  $c = clone $v;
  foreach (PASSWORD_FIELDS as $f) unset($c->$f);
  foreach (['personal', 'basic'] as $sub) {
    if (isset($c->$sub) && is_object($c->$sub)) {
      $c->$sub = clone $c->$sub;
      foreach (PASSWORD_FIELDS as $f) unset($c->$sub->$f);
    }
  }
  return $c;
}
function password_in($v): string {
  $p = get($v, 'password') ?? get($v, 'personal', 'password') ?? get($v, 'basic', 'password');
  return is_string($p) ? $p : '';
}
function set_account_password(string $kind, $record, string $password): void {
  $hash = hash_password($password);
  $refId = id_of($record);
  foreach (logins_of($record) as $login) {
    $existing = account_get($kind, $login);
    if ($existing && $existing['ref_id'] !== $refId) continue; // login owned by someone else
    account_save(['id' => $existing['id'] ?? ('acc-' . bin2hex(random_bytes(8))), 'kind' => $kind, 'login' => $login,
      'password_hash' => $hash, 'ref_id' => $refId, 'created_at' => $existing['created_at'] ?? now_ms()]);
  }
}
function is_own_profile(string $kind, string $id, array $p): bool {
  return ($kind === 'broker' && $p['brokerId'] === $id) || ($kind === 'affiliate' && $p['affiliateId'] === $id) || ($kind === 'user' && $p['userId'] === $id);
}
function settings_doc() {
  try { $s = doc_get('auricity_settings'); return $s === MISSING ? new stdClass() : $s; } catch (Throwable $e) { return new stdClass(); }
}
function strip_private_settings($doc) {
  if (!is_object($doc)) return $doc;
  $d = clone $doc;
  foreach (PRIVATE_SETTING_FIELDS as $f) unset($d->$f);
  return $d;
}

// ---------------------------------------------------------------------------
// Read
// ---------------------------------------------------------------------------
function read_for(string $key, array $policy, array $p) {
  if (!collection_exists($key)) {
    $doc = doc_get($key);
    if ($doc === MISSING) return $policy['kind'] === 'content' ? MISSING : [];
    if ($p['admin']) return $key === 'auricity_settings' ? strip_private_settings($doc) : $doc;
    if ($policy['kind'] !== 'content') return is_array($doc) ? [] : null;
    if (is_array($doc) && isset($policy['publicFilter'])) $doc = array_values(array_filter($doc, fn($v) => $policy['publicFilter']($v, $p)));
    return isset($policy['publicView']) ? $policy['publicView']($doc) : $doc;
  }
  $records = records_list($key);
  $values = array_map(fn($r) => $r['value'], $records);
  if ($policy['kind'] === 'accounts') $values = array_map('strip_secrets', $values);
  if ($p['admin']) return array_values($values);
  if ($policy['kind'] === 'content') {
    if (isset($policy['publicFilter'])) $values = array_filter($values, fn($v) => $policy['publicFilter']($v, $p));
  } else {
    $values = array_filter($values, fn($v) => call_owner($policy, $v, $p) || submitted_by($v, $p));
  }
  if ($policy['kind'] === 'accounts') {
    $kind = kind_for_key($key);
    $mine = $kind === 'broker' ? $p['brokerId'] : ($kind === 'affiliate' ? $p['affiliateId'] : $p['userId']);
    $values = $mine ? array_filter(array_map(fn($r) => strip_secrets($r['value']), $records), fn($v) => id_of($v) === $mine) : [];
  }
  $values = array_values($values);
  return isset($policy['publicView']) ? array_map($policy['publicView'], $values) : $values;
}

function route_store_get(string $key): void {
  $policy = policy_for($key);
  if (!$policy) fail(404, 'Not found');
  $v = read_for($key, $policy, principal());
  respond(200, ['key' => $key, 'value' => $v === MISSING ? null : $v]);
}

// ---------------------------------------------------------------------------
// Write. Body: { value, knownIds? } — see the Node version for the semantics:
// records the browser knew about and removed are deleted; nothing else is.
// ---------------------------------------------------------------------------
function route_store_put(string $key): void {
  $policy = policy_for($key);
  if (!$policy) fail(404, 'Not found');
  $body = body();
  if (!property_exists($body, 'value')) fail(400, 'Request body must be { "value": ... }');
  $p = principal();
  $value = $body->value;
  $accountKind = kind_for_key($key);

  $isColl = collection_exists($key);
  // Delta save: `value` holds only changed records, `allIds` every id the browser still has.
  $allIds = is_array($body->allIds ?? null) ? array_map('strval', array_slice($body->allIds, 0, 20000)) : null;
  $treatAsCollection = is_record_array($value) && ($allIds !== null || count($value) > 0 || $isColl || $policy['kind'] !== 'content' || $key === 'auricity_properties');
  if (!$treatAsCollection) {
    if ($isColl) fail(400, 'Every item needs an id');
    if (!$p['admin']) fail(403, 'Admin login required');
    doc_set($key, $key === 'auricity_settings' ? strip_private_settings($value) : $value);
    respond(200, ['ok' => true]);
  }

  $incoming = array_slice($value, 0, 5000);
  $existingList = records_list($key);
  $existing = [];
  foreach ($existingList as $r) $existing[$r['id']] = $r['value'];
  $knownIds = is_array($body->knownIds ?? null) ? array_map('strval', array_slice($body->knownIds, 0, 10000)) : [];
  $incomingIds = [];
  foreach ($incoming as $it) $incomingIds[id_of($it)] = true;
  if ($allIds !== null) foreach ($allIds as $id) $incomingIds[$id] = true;

  $upserts = []; $inserts = []; $rejected = 0; $reasons = [];
  $settings = null;
  $getSettings = function () use (&$settings) { return $settings ??= settings_doc(); };

  $brokerSync = [];
  foreach ($incoming as $item) {
    $id = id_of($item);
    if (array_key_exists($id, $existing)) {
      $prev = $existing[$id];
      if ($p['admin']) {
        $next = $item;
        if ($accountKind) {
          $pw = password_in($item);
          if (strlen($pw) >= 6) set_account_password($accountKind, $item, $pw);
          $next = strip_secrets($item);
        }
        if (is_object($next)) {
          $next = pay_keep_package($key, $prev, clone $next);
          if ($key === 'auricity_properties') $next = property_admin_hook($prev, $next);
          if ($accountKind === 'broker' && broker_admin_hook($prev, $next)) $brokerSync[] = $id;
        }
        if (enc($next) !== enc($prev)) $upserts[] = ['id' => $id, 'value' => $next];
      } elseif (call_owner($policy, $prev, $p) || ($accountKind && is_own_profile($accountKind, $id, $p))) {
        $clean = sanitize_item($policy, $item);
        if (!$clean) { $rejected++; continue; }
        $next = isset($policy['prepareOwnerUpdate']) ? $policy['prepareOwnerUpdate']($prev, $clean, $p) : $clean;
        if ($accountKind) {
          $next = strip_secrets($next);
          foreach (PROTECTED_PROFILE_FIELDS as $f) { if (is_object($prev) && property_exists($prev, $f)) $next->$f = $prev->$f; else unset($next->$f); }
        }
        if (enc($next) !== enc($prev)) $upserts[] = ['id' => $id, 'value' => $next];
      }
      continue;
    }
    // New record
    if ($p['admin']) {
      $next = $item;
      if ($accountKind) {
        $pw = password_in($item);
        if (strlen($pw) >= 6) set_account_password($accountKind, $item, $pw);
        $next = strip_secrets($item);
      }
      if (is_object($next) && $key === 'auricity_properties') $next = property_admin_hook(null, clone $next);
      $upserts[] = ['id' => $id, 'value' => $next];
      continue;
    }
    if ($accountKind) { $rejected++; continue; } // use /api/auth/{kind}/register
    $allowed = isset($policy['canInsert']) ? $policy['canInsert']($p) : $policy['kind'] === 'inbox';
    if (!$allowed) { $rejected++; continue; }
    if (!empty($policy['requiresLogin']) && !is_signed_in($p)) {
      if ($policy['requiresLogin'] === 'always' || get($getSettings(), 'requireLoginForEnquiries') !== false) {
        $reasons[] = LOGIN_REQUIRED_MSG; $rejected++; continue;
      }
    }
    if (isset($policy['beforeInsert'])) {
      $all = array_merge(array_map(fn($r) => $r['value'], $existingList), array_map(fn($r) => $r['value'], $inserts));
      $refusal = $policy['beforeInsert']($item, $all, $p, $getSettings());
      if ($refusal) { $reasons[] = $refusal; $rejected++; continue; }
    }
    if (strlen(enc($item)) > ($policy['maxItemBytes'] ?? 256 * 1024)) { $rejected++; continue; }
    $clean = sanitize_item($policy, $item);
    if (!$clean) { $rejected++; continue; }
    if (!rate_hit("insert:$key", $policy['insertPerHour'] ?? 20, 3600000)) fail(429, 'Too many submissions. Please try again later.');
    $prepared = isset($policy['prepareInsert']) ? $policy['prepareInsert']($clean, $p) : $clean;
    if ($p['userId']) $prepared->submittedByUserId = $p['userId'];
    $inserts[] = ['id' => $id, 'value' => $prepared];
  }

  $deletions = [];
  foreach ($knownIds as $id) {
    if (isset($incomingIds[$id]) || !array_key_exists($id, $existing)) continue;
    if ($p['admin'] || call_owner($policy, $existing[$id], $p)) $deletions[] = $id;
  }

  if ($upserts) records_upsert($key, $upserts);
  foreach ($brokerSync as $bid) broker_package_sync($bid);
  if ($inserts) records_insert_if_absent($key, $inserts);
  if ($deletions) {
    records_delete($key, $deletions);
    if ($accountKind) foreach ($deletions as $id) account_delete_by_ref($accountKind, $id);
  }
  if (!$upserts && !$inserts && !$deletions && $rejected && !$p['admin']) {
    fail(403, $reasons[0] ?? 'Not allowed', ['reasons' => $reasons]);
  }
  if (!$existingList && !$upserts && !$inserts && $p['admin']) records_upsert($key, []);
  respond(200, ['ok' => true, 'saved' => count($upserts) + count($inserts), 'deleted' => count($deletions)]);
}

function route_store_delete(string $key, string $id): void {
  $policy = policy_for($key);
  if (!$policy) fail(404, 'Not found');
  $p = principal();
  $prev = null;
  foreach (records_list($key) as $r) if ($r['id'] === $id) { $prev = $r; break; }
  if (!$prev) fail(404, 'Not found');
  if (!$p['admin'] && !call_owner($policy, $prev['value'], $p)) fail(403, 'Not allowed');
  records_delete($key, [$id]);
  if ($k = kind_for_key($key)) account_delete_by_ref($k, $id);
  respond(200, ['ok' => true, 'id' => $id]);
}

// ---------------------------------------------------------------------------
// Admin PIN
// ---------------------------------------------------------------------------
function admin_account(): ?array {
  $acc = account_get('admin', 'admin');
  if ($acc) return $acc;
  $pin = trim((string)(config()['admin_pin'] ?? ''));
  if ($pin === '') return null;
  $acc = ['id' => 'acc-admin', 'kind' => 'admin', 'login' => 'admin', 'password_hash' => hash_password($pin), 'ref_id' => null, 'created_at' => now_ms()];
  account_save($acc);
  return $acc;
}

function route_admin_login(): void {
  if (!rate_hit('login:admin', 8, 15 * 60000)) fail(429, 'Too many attempts. Wait 15 minutes and try again.');
  $acc = admin_account();
  if (!$acc) fail(503, 'Admin PIN is not set on the server (api/config.php → admin_pin).');
  $pin = trim((string)(body()->pin ?? ''));
  if ($pin === '' || !verify_password($pin, $acc['password_hash'])) fail(401, 'Invalid PIN');
  rate_reset('login:admin');
  respond(200, ['token' => sign_token('admin', 'admin', 12)]);
}

function route_admin_change_pin(): void {
  require_admin();
  $b = body();
  $next = trim((string)($b->newPin ?? ''));
  if (strlen($next) < 6) fail(400, 'New PIN must be at least 6 characters.');
  $acc = admin_account();
  if (!$acc || !verify_password(trim((string)($b->currentPin ?? '')), $acc['password_hash'])) fail(401, 'Current PIN is wrong.');
  $acc['password_hash'] = hash_password($next);
  account_save($acc);
  respond(200, ['ok' => true]);
}

// ---------------------------------------------------------------------------
// Broker / affiliate / website-user accounts
// ---------------------------------------------------------------------------
function route_account_register(string $kind): void {
  $key = ACCOUNT_KEYS[$kind] ?? null;
  if (!$key) fail(404, 'Not found');
  $policy = policy_for($key);
  $b = body();
  $record = $b->record ?? null;
  $password = (string)($b->password ?? '') ?: password_in($record);
  if (!is_object($record) || id_of($record) === '') fail(400, 'Invalid registration');
  if ($weak = password_problem($password)) fail(400, $weak);
  if (strlen(enc($record)) > ($policy['maxItemBytes'] ?? 1024 * 1024)) fail(413, 'Registration is too large (photos?)');
  if (!rate_hit("register:$kind", $policy['insertPerHour'] ?? 5, 3600000)) fail(429, 'Too many registrations from this network. Try again later.');
  $logins = logins_of($record);
  if (!$logins) fail(400, 'Mobile number or email is required.');
  foreach ($logins as $l) if (account_get($kind, $l)) fail(409, 'An account with this mobile/email already exists. Please sign in.');
  $clean = strip_secrets($record);
  if ($kind !== 'user') $clean->status = 'under_review';
  unset($clean->reviewedAt, $clean->reviewerNotes, $clean->adminNotes);
  if (!records_insert_if_absent($key, [['id' => id_of($clean), 'value' => $clean]])) fail(409, 'Application already exists.');
  set_account_password($kind, $clean, $password);
  $token = $kind === 'user' ? sign_token('user', id_of($clean), 24 * 30) : null;
  respond(201, ['ok' => true, 'record' => $clean, 'token' => $token]);
}

function route_account_login(string $kind): void {
  $key = ACCOUNT_KEYS[$kind] ?? null;
  if (!$key) fail(404, 'Not found');
  if (!rate_hit("login:$kind", 8, 15 * 60000)) fail(429, 'Too many attempts. Wait 15 minutes and try again.');
  $b = body();
  $login = normalise_login($b->login ?? '');
  $acc = $login !== '' ? account_get($kind, $login) : null;
  if (!$acc || !verify_password((string)($b->password ?? ''), $acc['password_hash'])) fail(401, 'Incorrect mobile/email or password.');
  $rec = null;
  foreach (records_list($key) as $r) if ($r['id'] === $acc['ref_id']) { $rec = $r; break; }
  if (!$rec) fail(404, 'Account profile not found. Contact support.');
  rate_reset("login:$kind");
  $record = strip_secrets($rec['value']);
  $status = (string)(get($record, 'status') ?? 'approved');
  $approved = $kind === 'user' || $status === 'approved';
  $token = $approved ? sign_token($kind, $rec['id'], $kind === 'user' ? 24 * 30 : 24, $kind === 'affiliate' ? (string)(get($record, 'affiliateId') ?? '') : null) : null;
  respond(200, ['ok' => true, 'record' => $record, 'approved' => $approved, 'token' => $token]);
}

function route_account_change_password(string $kind): void {
  $key = ACCOUNT_KEYS[$kind] ?? null;
  if (!$key) fail(404, 'Not found');
  $p = principal();
  $b = body();
  $id = (string)($b->id ?? '');
  $next = (string)($b->newPassword ?? '');
  if ($weak = password_problem($next)) fail(400, $weak);
  $rec = null;
  foreach (records_list($key) as $r) if ($r['id'] === $id) { $rec = $r; break; }
  if (!$rec) fail(404, 'Account not found');
  if (!$p['admin']) {
    if (!is_own_profile($kind, $id, $p)) fail(403, 'Not allowed');
    $acc = account_by_ref($kind, $id);
    if (!$acc || !verify_password((string)($b->currentPassword ?? ''), $acc['password_hash'])) fail(401, 'Current password is wrong.');
  }
  set_account_password($kind, $rec['value'], $next);
  respond(200, ['ok' => true]);
}

// ---------------------------------------------------------------------------
// Contact messages
// ---------------------------------------------------------------------------
const CONTACT_KEY = 'auricity_contact_messages';
function clean_text($v, int $max): string {
  return mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', trim((string)($v ?? ''))), 0, $max);
}
function route_contact_post(): void {
  if (!rate_hit('contact', 5, 10 * 60000)) fail(429, 'Too many messages. Please try again later.');
  $b = body();
  if (trim((string)($b->website ?? '')) !== '') fail(400, 'Invalid submission');
  $name = clean_text($b->name ?? '', 120); $email = clean_text($b->email ?? '', 160); $phone = clean_text($b->phone ?? '', 40);
  $subject = clean_text($b->subject ?? '', 180); $type = clean_text($b->inquiryType ?? '', 80); $msg = clean_text($b->message ?? '', 5000);
  if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $subject === '' || mb_strlen($msg) < 10 || $type === '') {
    fail(400, 'Please provide valid required fields.');
  }
  $now = now_iso();
  $rec = (object)['id' => 'contact-' . now_ms() . '-' . bin2hex(random_bytes(4)), 'name' => $name, 'email' => $email, 'subject' => $subject,
    'inquiryType' => $type, 'message' => $msg, 'status' => 'new', 'createdAt' => $now, 'updatedAt' => $now];
  if ($phone !== '') $rec->phone = $phone;
  records_insert_if_absent(CONTACT_KEY, [['id' => $rec->id, 'value' => $rec]]);
  respond(201, ['ok' => true, 'id' => $rec->id]);
}
function route_contact_list(): void { require_admin(); respond(200, ['value' => array_map(fn($r) => $r['value'], records_list(CONTACT_KEY))]); }
function route_contact_patch(string $id): void {
  require_admin();
  $rec = null;
  foreach (records_list(CONTACT_KEY) as $r) if ($r['id'] === $id) { $rec = $r; break; }
  if (!$rec) fail(404, 'Message not found');
  $b = body();
  $next = clone $rec['value'];
  if (in_array($b->status ?? null, ['new', 'read', 'in_progress', 'resolved', 'archived'], true)) $next->status = $b->status;
  if (property_exists($b, 'adminNotes')) $next->adminNotes = clean_text($b->adminNotes, 2000);
  $next->updatedAt = now_iso();
  records_upsert(CONTACT_KEY, [['id' => $id, 'value' => $next]]);
  respond(200, ['value' => $next]);
}
function route_contact_delete(string $id): void { require_admin(); records_delete(CONTACT_KEY, [$id]); respond(200, ['ok' => true]); }

// ---------------------------------------------------------------------------
// Broker verification documents (private: admin only)
// ---------------------------------------------------------------------------
function route_doc_upload(): void {
  if (!rate_hit('docs', 15, 3600000)) fail(429, 'Too many uploads. Try again later.');
  $b = body();
  $type = (string)($b->type ?? '');
  if (empty($b->data) || empty($b->name) || !in_array($type, ['application/pdf', 'image/jpeg', 'image/png'], true)) fail(400, 'Valid PDF, JPG or PNG document is required');
  $bytes = base64_decode((string)$b->data, true);
  if ($bytes === false || $bytes === '' || strlen($bytes) > 5 * 1024 * 1024) fail(400, 'Document must be 5 MB or smaller');
  $name = substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', basename(str_replace('\\', '/', (string)$b->name))), 0, 200);
  $key = bin2hex(random_bytes(24));
  file_put($key, $type, $name, $bytes);
  respond(200, ['storageKey' => $key, 'name' => $name, 'type' => $type, 'size' => strlen($bytes)]);
}
function route_doc_get(string $key): void {
  $q = isset($_GET['auth']) ? verify_token((string)$_GET['auth']) : null;
  if (!principal()['admin'] && ($q['role'] ?? '') !== 'admin') fail(403, 'Admin authorization required');
  if (!preg_match('/^[a-f0-9]{48}$/', $key)) fail(400, 'Invalid document key');
  $f = file_get($key);
  if (!$f) fail(404, 'Document not found');
  header('Content-Type: ' . $f['mime']);
  header('Content-Disposition: inline; filename="' . $f['name'] . '"');
  header('Cache-Control: private, no-store');
  echo $f['data'];
  exit;
}

// ---------------------------------------------------------------------------
// Admin backup / restore / reset
// ---------------------------------------------------------------------------
function route_backup(): void {
  require_admin();
  $out = new stdClass();
  $admin = ['admin' => true, 'brokerId' => null, 'affiliateId' => null, 'affiliateCode' => null, 'userId' => null];
  foreach (policies() as $key => $policy) {
    $v = read_for($key, $policy, $admin);
    $out->$key = $v === MISSING ? null : $v;
  }
  header('Content-Disposition: attachment; filename="auricity-backup-' . gmdate('Y-m-d') . '.json"');
  respond(200, ['exportedAt' => now_iso(), 'data' => $out, 'onlinePayments' => pay_backup()]);
}

const LEGACY_BACKUP_NAMES = [
  'allProperties' => 'auricity_properties', 'projects' => 'auricity_projects', 'offers' => 'auricity_offers',
  'homePageConfig' => 'auricity_home_page_config', 'cmsPages' => 'auricity_cms_pages', 'navigationConfig' => 'auricity_nav_config',
  'settings' => 'auricity_settings', 'realtors' => 'auricity_realtors', 'clubCardsConfig' => 'auricity_club_cards',
  'bannerAds' => 'auricity_banner_ads', 'cmsBlogs' => 'auricity_cms_blogs', 'trainingBlogs' => 'auricity_training_blogs',
  'knowledgeHubConfig' => 'auricity_knowledge_hub_config', 'leads' => 'auricity_leads', 'serviceBookings' => 'auricity_bookings',
  'contactPageConfig' => 'auricity_contact_page_config', 'contactMessages' => 'auricity_contact_messages',
];

function route_restore(): void {
  require_admin();
  $b = body();
  $source = (isset($b->data) && is_object($b->data)) ? get_object_vars($b->data) : [];
  if (!isset($b->data)) foreach (LEGACY_BACKUP_NAMES as $name => $key) if (property_exists($b, $name)) $source[$key] = $b->$name;
  $restored = [];
  foreach ($source as $key => $value) {
    $policy = policy_for((string)$key);
    if (!$policy || $value === null) continue;
    key_clear($key);
    if (is_record_array($value) && (count($value) > 0 || $policy['kind'] !== 'content')) {
      $kind = kind_for_key($key);
      records_upsert($key, array_map(fn($v) => ['id' => id_of($v), 'value' => $kind ? strip_secrets($v) : $v], $value));
    } else {
      doc_set($key, $key === 'auricity_settings' ? strip_private_settings($value) : $value);
    }
    $restored[] = $key;
  }
  respond(200, ['ok' => true, 'restored' => $restored]);
}

function route_reset_content(): void {
  require_admin();
  $cleared = [];
  foreach (policies() as $key => $policy) {
    if ($policy['kind'] === 'content' && !in_array($key, ['auricity_properties', 'auricity_settings', 'auricity_packages'], true)) { key_clear($key); $cleared[] = $key; }
  }
  respond(200, ['ok' => true, 'cleared' => $cleared]);
}

// ---------------------------------------------------------------------------
// Admin media upload (banner videos, images) → /uploads/<file>
// ---------------------------------------------------------------------------
function upload_dir(): string {
  $d = config()['upload_dir'] ?? (__DIR__ . '/../../uploads');
  if (!is_dir($d)) @mkdir($d, 0755, true);
  $ht = $d . '/.htaccess';
  if (!is_file($ht)) @file_put_contents($ht, "# Uploaded media only: never run scripts here\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar\nRemoveType .php .phtml .phar\n<FilesMatch \"\\.(php|phtml|phar|php[0-9])$\">\n  Require all denied\n</FilesMatch>\n");
  return $d;
}

function route_media_upload(): void {
  require_admin();
  $types = ['video/mp4' => '.mp4', 'video/webm' => '.webm', 'video/quicktime' => '.mov', 'image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp', 'image/gif' => '.gif'];
  $type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
  if (!isset($types[$type])) fail(400, 'MP4/WebM video ya JPG/PNG/WebP image bhejiye.');
  $max = (int)(config()['max_upload_mb'] ?? 60) * 1024 * 1024;
  $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
  if ($len > $max) fail(413, 'File bahut badi hai (max ' . intdiv($max, 1048576) . ' MB).');
  $name = now_ms() . '-' . bin2hex(random_bytes(6)) . $types[$type];
  $in = fopen('php://input', 'rb');
  $out = fopen(upload_dir() . '/' . $name, 'wb');
  $size = stream_copy_to_stream($in, $out, $max + 1);
  fclose($in); fclose($out);
  if (!$size) { @unlink(upload_dir() . '/' . $name); fail(400, 'File khaali hai ya server ne accept nahi ki (hosting upload limit check karein).'); }
  if ($size > $max) { @unlink(upload_dir() . '/' . $name); fail(413, 'File bahut badi hai.'); }
  respond(201, ['url' => '/uploads/' . $name, 'size' => $size, 'type' => $type]);
}
