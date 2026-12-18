<?php
// Password hashing (PBKDF2-SHA256), signed session tokens, the signed-in principal.
declare(strict_types=1);

const PBKDF2_ITER = 120000;

function hash_password(string $pw): string {
  $salt = random_bytes(16);
  $hash = hash_pbkdf2('sha256', $pw, $salt, PBKDF2_ITER, 32, true);
  return 'pbkdf2$sha256$' . PBKDF2_ITER . '$' . base64_encode($salt) . '$' . base64_encode($hash);
}

function verify_password(string $pw, string $stored): bool {
  $parts = explode('$', $stored);
  if (count($parts) !== 5 || $parts[0] !== 'pbkdf2' || $parts[1] !== 'sha256') return false;
  $salt = base64_decode($parts[3], true);
  $expected = base64_decode($parts[4], true);
  if ($salt === false || $expected === false) return false;
  $actual = hash_pbkdf2('sha256', $pw, $salt, (int)$parts[2], strlen($expected), true);
  return hash_equals($expected, $actual);
}

function password_problem(string $pw): ?string {
  if (strlen($pw) < 8) return 'Password kam se kam 8 characters ka hona chahiye.';
  if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) return 'Password mein kam se kam ek letter aur ek number hona chahiye.';
  if (preg_match('/^(password|12345678|qwerty)/i', $pw)) return 'Ye password bahut common hai, koi aur chuniye.';
  return null;
}

function b64url(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64url_dec(string $s) { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

function auth_secret(): string {
  static $secret = null;
  if ($secret !== null) return $secret;
  $c = config();
  if (!empty($c['auth_secret']) && strlen((string)$c['auth_secret']) >= 16) return $secret = (string)$c['auth_secret'];
  $stored = doc_get('_server_auth_secret');
  if (!is_string($stored) || strlen($stored) < 32) {
    $stored = base64_encode(random_bytes(48));
    doc_set('_server_auth_secret', $stored);
  }
  return $secret = $stored;
}

function sign_token(string $role, string $sub, int $ttlHours = 12, ?string $extra = null): string {
  $data = ['r' => $role, 's' => $sub, 'e' => now_ms() + $ttlHours * 3600000];
  if ($extra) $data['x'] = $extra;
  $payload = b64url(json_encode($data));
  return $payload . '.' . b64url(hash_hmac('sha256', $payload, auth_secret(), true));
}

function verify_token(string $token): ?array {
  $parts = explode('.', $token);
  if (count($parts) !== 2) return null;
  [$payload, $sig] = $parts;
  if (!hash_equals(b64url(hash_hmac('sha256', $payload, auth_secret(), true)), $sig)) return null;
  $data = json_decode((string)b64url_dec($payload), true);
  if (!is_array($data) || !isset($data['e']) || $data['e'] < now_ms()) return null;
  return ['role' => (string)($data['r'] ?? ''), 'sub' => (string)($data['s'] ?? ''), 'extra' => isset($data['x']) ? (string)$data['x'] : null];
}

/** Everyone signed in on this request (admin + broker + affiliate + user tokens may coexist). */
function principal(): array {
  static $p = null;
  if ($p !== null) return $p;
  $p = ['admin' => false, 'brokerId' => null, 'affiliateId' => null, 'affiliateCode' => null, 'userId' => null];
  $raw = (string)($_SERVER['HTTP_X_AURICITY_AUTH'] ?? '');
  foreach (array_slice(array_filter(array_map('trim', explode(',', $raw))), 0, 4) as $t) {
    $v = verify_token($t);
    if (!$v) continue;
    if ($v['role'] === 'admin') $p['admin'] = true;
    if ($v['role'] === 'broker') $p['brokerId'] = $v['sub'];
    if ($v['role'] === 'affiliate') { $p['affiliateId'] = $v['sub']; $p['affiliateCode'] = $v['extra']; }
    if ($v['role'] === 'user') $p['userId'] = $v['sub'];
  }
  return $p;
}

function require_admin(): void { if (!principal()['admin']) fail(403, 'Admin login required'); }

function normalise_login($v): string {
  $s = strtolower(trim((string)($v ?? '')));
  if (strpos($s, '@') !== false) return $s;
  $digits = preg_replace('/[^0-9]/', '', $s);
  return strlen($digits) > 10 ? substr($digits, -10) : $digits;
}
