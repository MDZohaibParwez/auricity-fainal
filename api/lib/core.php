<?php
// Core helpers: config, database, JSON responses, schema.
// JSON is always decoded into stdClass objects (never associative arrays) so
// that an empty object {} stays {} when it is saved again.

declare(strict_types=1);

const SCHEMA_VERSION = '1';

function config(): array {
  static $cfg = null;
  if ($cfg !== null) return $cfg;
  $file = __DIR__ . '/../config.php';
  $cfg = is_file($file) ? (require $file) : [];
  // Environment variables (local development) override the file.
  $env = [
    'db_host' => getenv('MYSQL_HOST'), 'db_port' => getenv('MYSQL_PORT'), 'db_name' => getenv('MYSQL_DATABASE'),
    'db_user' => getenv('MYSQL_USER'), 'db_pass' => getenv('MYSQL_PASSWORD'),
    'admin_pin' => getenv('AURICITY_ADMIN_PIN'), 'gemini_api_key' => getenv('GEMINI_API_KEY'),
    'auth_secret' => getenv('AUTH_SECRET'), 'upload_dir' => getenv('UPLOAD_DIR'),
    'razorpay_key_id' => getenv('RAZORPAY_KEY_ID'), 'razorpay_key_secret' => getenv('RAZORPAY_KEY_SECRET'),
    'razorpay_webhook_secret' => getenv('RAZORPAY_WEBHOOK_SECRET'), 'razorpay_api_base' => getenv('RAZORPAY_API_BASE'), 'mcp_api_key' => getenv('AURICITY_MCP_KEY'),
  ];
  foreach ($env as $k => $v) if ($v !== false && $v !== '') $cfg[$k] = $v;
  return $cfg;
}

function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = config();
  if (empty($c['db_name']) || empty($c['db_user'])) {
    throw new RuntimeException('Database is not configured (api/config.php).');
  }
  $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'] ?? 'localhost', (int)($c['db_port'] ?? 3306), $c['db_name']);
  $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'] ?? '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);
  ensure_schema($pdo);
  return $pdo;
}

function ensure_schema(PDO $pdo): void {
  try {
    $v = $pdo->query("SELECT v FROM auricity_kv WHERE k = '_schema_version'")->fetchColumn();
    if ($v === json_encode(SCHEMA_VERSION)) return;
  } catch (Throwable $e) { /* tables missing: create below */ }
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_kv (
    k VARCHAR(120) NOT NULL PRIMARY KEY, v LONGTEXT NOT NULL,
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_records (
    k VARCHAR(120) NOT NULL, id VARCHAR(200) NOT NULL, v LONGTEXT NOT NULL, created_at BIGINT NOT NULL,
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (k, id), KEY idx_records_k_created (k, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_accounts (
    id VARCHAR(80) NOT NULL PRIMARY KEY, kind VARCHAR(20) NOT NULL, login VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, ref_id VARCHAR(200) NULL, created_at BIGINT NOT NULL,
    UNIQUE KEY uq_accounts_kind_login (kind, login), KEY idx_accounts_ref (kind, ref_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_files (
    id VARCHAR(80) NOT NULL PRIMARY KEY, mime VARCHAR(100) NOT NULL, name VARCHAR(255) NOT NULL,
    size INT NOT NULL, data LONGBLOB NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_rate (
    k VARCHAR(190) NOT NULL PRIMARY KEY, window_start BIGINT NOT NULL, hits INT NOT NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  // One-time migration from the very first `auricity_properties` table.
  try {
    $hasLegacy = $pdo->query("SHOW TABLES LIKE 'auricity_properties'")->fetchColumn();
    $hasNew = $pdo->query("SELECT 1 FROM auricity_records WHERE k = 'auricity_properties' LIMIT 1")->fetchColumn();
    if ($hasLegacy && !$hasNew) {
      $now = now_ms();
      $ins = $pdo->prepare('INSERT IGNORE INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, ?)');
      $ins->execute(['auricity_properties', COLLECTION_MARKER, 'null', 0]);
      foreach ($pdo->query('SELECT id, value FROM auricity_properties') as $row) {
        $ins->execute(['auricity_properties', (string)$row['id'], (string)$row['value'], $now]);
      }
    }
  } catch (Throwable $e) { /* ignore */ }
  $st = $pdo->prepare('INSERT INTO auricity_kv (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
  $st->execute(['_schema_version', json_encode(SCHEMA_VERSION)]);
}

function now_ms(): int { return (int) floor(microtime(true) * 1000); }
function now_iso(): string { return gmdate('Y-m-d\TH:i:s.') . sprintf('%03dZ', (int)(microtime(true) * 1000) % 1000); }

function enc($v): string {
  return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
}
function dec(string $s) { return json_decode($s, false, 512, JSON_INVALID_UTF8_SUBSTITUTE); }

function respond(int $status, $body): void {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo enc($body);
  exit;
}
function fail(int $status, string $msg, array $extra = []): void { respond($status, ['error' => $msg] + $extra); }

/** Request body as an object (empty object if none). */
function body(): object {
  static $b = null;
  if ($b !== null) return $b;
  $raw = file_get_contents('php://input') ?: '';
  $d = $raw !== '' ? dec($raw) : null;
  $b = is_object($d) ? $d : new stdClass();
  return $b;
}

/** Safe nested getter: get($obj, 'personal', 'mobile'). */
function get($v, string ...$path) {
  foreach ($path as $p) {
    if (is_object($v) && property_exists($v, $p)) $v = $v->$p;
    elseif (is_array($v) && array_key_exists($p, $v)) $v = $v[$p];
    else return null;
  }
  return $v;
}

function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'); }

/** Fixed-window rate limit stored in MySQL (works across PHP requests). */
function rate_hit(string $bucket, int $max, int $windowMs): bool {
  $pdo = db();
  $k = substr($bucket . ':' . client_ip(), 0, 190);
  $now = now_ms();
  $row = $pdo->prepare('SELECT window_start, hits FROM auricity_rate WHERE k = ?');
  $row->execute([$k]);
  $r = $row->fetch();
  if (!$r || ((int)$r['window_start'] + $windowMs) < $now) {
    $pdo->prepare('REPLACE INTO auricity_rate (k, window_start, hits) VALUES (?, ?, 1)')->execute([$k, $now]);
    if (mt_rand(1, 50) === 1) $pdo->prepare('DELETE FROM auricity_rate WHERE window_start < ?')->execute([$now - 86400000]);
    return true;
  }
  $pdo->prepare('UPDATE auricity_rate SET hits = hits + 1 WHERE k = ?')->execute([$k]);
  return ((int)$r['hits'] + 1) <= $max;
}
function rate_reset(string $bucket): void {
  db()->prepare('DELETE FROM auricity_rate WHERE k = ?')->execute([substr($bucket . ':' . client_ip(), 0, 190)]);
}
