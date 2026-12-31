<?php
// Claude connector (MCP server) for Auricity.
//
// Lets the site owner run the website from Claude (or any MCP client): add and
// edit properties, projects and blogs with photos, and change every other
// piece of site content, using the same database the admin panel uses.
//
//   Endpoint:  https://<site>/api/mcp/<connector-key>
//         or:  https://<site>/api/mcp   with header  Authorization: Bearer <connector-key>
//   Key:       'mcp_api_key' in api/config.php (32+ random characters).
//
// Transport: MCP "Streamable HTTP", stateless, plain JSON responses (no SSE),
// which works on shared PHP hosting. Every tool call is written to an audit
// log (table auricity_mcp_log) with the before/after value of what it changed,
// so any change can be undone with the undo_change tool.
declare(strict_types=1);

require_once __DIR__ . '/mcp_tools.php';

const MCP_PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];
const MCP_SERVER_VERSION = '1.1.0';
const MCP_MAX_PHOTO_BYTES = 15 * 1024 * 1024;   // per downloaded / uploaded photo (before resizing)
const MCP_PHOTO_MAX_SIDE = 2000;                 // photos are resized to this many pixels on the long side

final class McpError extends RuntimeException {}

// ---------------------------------------------------------------------------
// Auth
// ---------------------------------------------------------------------------
function mcp_key(): string {
  $k = trim((string)(config()['mcp_api_key'] ?? ''));
  return strlen($k) >= 32 ? $k : '';
}

function mcp_presented_key(?string $pathKey): string {
  if ($pathKey !== null && $pathKey !== '') return $pathKey;
  $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
  if (stripos($h, 'Bearer ') === 0) return trim(substr($h, 7));
  return trim((string)($_SERVER['HTTP_X_MCP_KEY'] ?? ''));
}

function site_base_url(): string {
  $cfg = rtrim((string)(config()['site_url'] ?? ''), '/');
  if ($cfg !== '') return $cfg;
  $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'auricity.com'));
  return 'https://' . ($host ?: 'auricity.com');
}

// ---------------------------------------------------------------------------
// HTTP entry point
// ---------------------------------------------------------------------------
function route_mcp(string $method, ?string $pathKey): void {
  $key = mcp_key();
  if ($key === '') fail(503, 'Claude connector is switched off. Add mcp_api_key (32+ random characters) to api/config.php.');
  $given = mcp_presented_key($pathKey);
  if ($given === '' || !hash_equals($key, $given)) {
    if (!rate_hit('mcp-auth-fail', 20, 15 * 60000)) fail(429, 'Too many wrong keys. Wait 15 minutes.');
    header('WWW-Authenticate: Bearer');
    fail(401, 'Wrong or missing connector key');
  }
  if ($method === 'GET' || $method === 'DELETE') {
    // No server-to-client stream and no sessions: everything is request/response.
    header('Allow: POST');
    fail(405, 'Use POST (MCP Streamable HTTP, JSON responses).');
  }
  if ($method !== 'POST') fail(405, 'Use POST');
  if (!rate_hit('mcp-calls', 600, 3600000)) fail(429, 'Too many requests this hour. Please wait a little.');

  $raw = file_get_contents('php://input') ?: '';
  $msg = $raw !== '' ? dec($raw) : null;
  if ($msg === null) mcp_send([mcp_error_obj(null, -32700, 'Parse error')]);

  $batch = is_array($msg);
  $messages = $batch ? $msg : [$msg];
  $out = [];
  foreach (array_slice($messages, 0, 20) as $m) {
    $r = mcp_handle_message($m);
    if ($r !== null) $out[] = $r;
  }
  if (!$out) { http_response_code(202); exit; }   // only notifications / responses
  mcp_send($batch ? $out : $out[0]);
}

function mcp_send($payload): void {
  http_response_code(200);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo enc($payload);
  exit;
}

function mcp_error_obj($id, int $code, string $message): array {
  return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

function mcp_handle_message($m): ?array {
  if (!is_object($m) || ($m->jsonrpc ?? '') !== '2.0') return mcp_error_obj(null, -32600, 'Invalid request');
  $hasId = property_exists($m, 'id');
  $id = $hasId ? $m->id : null;
  $method = (string)($m->method ?? '');
  if ($method === '') return null;              // a response from the client: nothing to do
  if (!$hasId) return null;                     // notification (e.g. notifications/initialized)
  $params = is_object($m->params ?? null) ? $m->params : new stdClass();
  try {
    switch ($method) {
      case 'initialize':
        $asked = (string)($params->protocolVersion ?? '');
        $version = in_array($asked, MCP_PROTOCOL_VERSIONS, true) ? $asked : MCP_PROTOCOL_VERSIONS[0];
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
          'protocolVersion' => $version,
          'capabilities' => ['tools' => ['listChanged' => false]],
          'serverInfo' => ['name' => 'auricity-website', 'title' => 'Auricity Website', 'version' => MCP_SERVER_VERSION],
          'instructions' => mcp_instructions(),
        ]];
      case 'ping':
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()];
      case 'tools/list':
        $tools = [];
        foreach (mcp_tools() as $name => $t) {
          $def = ['name' => $name, 'title' => $t['title'], 'description' => $t['description'], 'inputSchema' => $t['schema']];
          $def['annotations'] = [
            'title' => $t['title'],
            'readOnlyHint' => !empty($t['readOnly']),
            'destructiveHint' => !empty($t['destructive']),
            'idempotentHint' => !empty($t['readOnly']),
            'openWorldHint' => false,
          ];
          $tools[] = $def;
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => $tools]];
      case 'tools/call':
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => mcp_call_tool((string)($params->name ?? ''), is_object($params->arguments ?? null) ? $params->arguments : new stdClass())];
      case 'resources/list':
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resources' => []]];
      case 'prompts/list':
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['prompts' => []]];
      default:
        return mcp_error_obj($id, -32601, "Method not found: $method");
    }
  } catch (Throwable $e) {
    error_log('[auricity mcp] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    return mcp_error_obj($id, -32603, 'Server error');
  }
}

function mcp_instructions(): string {
  return implode("\n", [
    'You are managing the Auricity real-estate website (Chhatrapati Sambhajinagar) for its owner.',
    'Reply in the language the owner writes in (Hindi, Hinglish, Marathi or English).',
    '- Before creating or changing anything, read the current data first (list/get tools) and tell the owner in one or two lines what you will change.',
    '- Deleting needs the owner\'s clear yes in this chat. Delete tools only work with confirm=true; call them without it first to see what would be deleted.',
    '- Photos: if the owner sends photo links, pass them in photo_urls. If they have photos on their phone, call create_photo_upload_link, give them the link, and after they say done, call get_uploaded_photos and attach the returned URLs.',
    '- To find where a text on the website is kept, use find_text. The small pill at the top of the homepage ("0% Brokerage • 100% Direct Owner Homes • Chhatrapati Sambhajinagar") is the heroBadgeText field in site_settings: parts are split by •, and an empty text hides the pill.',
    '- Prices are in Indian Rupees as plain numbers (65 lakh = 6500000, 1.2 crore = 12000000).',
    '- Do not change the theme (colours, fonts) unless the owner asks for it.',
    '- SCREENSHOTS: when the owner sends a screenshot, look at it closely (page, title, text, what is missing or wrong). Then call check_website with the title or words you can read, or find_text for a wrong text. Repair it at once when a tool can do it, read the item again to be sure, and give the page link. If it is a layout or button fault that no tool changes, call report_code_problem and say honestly that it needs a website update. Never say something is repaired when it is not.',
    '- SOCIAL VIDEOS: create_social_video gives a phone link for raw clips; editing and posting then run by themselves. list_social_videos shows where each one stands. Post at once only after the owner\'s yes.',
    '- Every change is logged. If something went wrong, get_activity_log shows recent changes and undo_change puts one back.',
    '- After a change, give the owner the page link from the tool result so they can check it on the website.',
  ]);
}

// ---------------------------------------------------------------------------
// Tool calls + audit log
// ---------------------------------------------------------------------------
$GLOBALS['mcp_changes'] = [];

function mcp_call_tool(string $name, object $args): array {
  $tools = mcp_tools();
  if (!isset($tools[$name])) return mcp_text_result("Unknown tool: $name", true);
  $tool = $tools[$name];
  $GLOBALS['mcp_changes'] = [];
  $GLOBALS['mcp_undo_of'] = null;
  $ok = true;
  try {
    foreach ($tool['schema']['required'] ?? [] as $req) {
      if (!property_exists($args, $req) || $args->$req === null || $args->$req === '') throw new McpError("Missing required field: $req");
    }
    $result = ($tool['run'])($args);
    $text = is_string($result) ? $result : enc_pretty($result);
  } catch (McpError $e) {
    $ok = false;
    $text = $e->getMessage();
  } catch (Throwable $e) {
    $ok = false;
    error_log('[auricity mcp] ' . $name . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $text = $e instanceof PDOException ? 'Database error. Please try again in a minute.' : 'Something went wrong on the server: ' . mb_substr($e->getMessage(), 0, 200);
  }
  $logId = null;
  try {
    $logId = mcp_log($name, $args, $ok, $ok ? mcp_summary_line($text) : $text);
    if ($ok && $logId && !empty($GLOBALS['mcp_undo_of'])) {
      db()->prepare('UPDATE auricity_mcp_log SET undone_by = ? WHERE id = ?')->execute([$logId, (int)$GLOBALS['mcp_undo_of']]);
    }
  } catch (Throwable $e) { error_log('[auricity mcp] log: ' . $e->getMessage()); }
  if ($ok && $logId && $GLOBALS['mcp_changes']) $text .= "\n\n(Change saved as activity #$logId. It can be undone with undo_change.)";
  return mcp_text_result($text, !$ok);
}

function mcp_text_result(string $text, bool $isError = false): array {
  if (strlen($text) > 90000) $text = mb_substr($text, 0, 90000) . "\n…(cut: ask for a smaller part, e.g. with a path, limit or offset)";
  return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
}

function enc_pretty($v): string {
  return json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
}

function mcp_summary_line(string $text): string {
  $d = json_decode($text, true);
  if (is_array($d) && isset($d['message'])) return mb_substr((string)$d['message'], 0, 480);
  return mb_substr(strtok($text, "\n") ?: '', 0, 480);
}

function mcp_schema(PDO $pdo): void {
  static $done = false;
  if ($done) return;
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_mcp_log (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, at BIGINT NOT NULL, tool VARCHAR(80) NOT NULL,
    args MEDIUMTEXT NOT NULL, ok TINYINT NOT NULL, summary VARCHAR(500) NOT NULL,
    changes LONGTEXT NULL, undone_by BIGINT NULL, ip VARCHAR(64) NOT NULL, KEY idx_mcp_log_at (at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $done = true;
}

/** Long strings (photos sent as data) are shortened before they go into the log. */
function mcp_log_args($v, int $depth = 0) {
  if ($depth > 6) return '…';
  if (is_string($v)) return mb_strlen($v) > 400 ? mb_substr($v, 0, 400) . '…(' . strlen($v) . ' bytes)' : $v;
  if (is_array($v)) return array_map(fn($x) => mcp_log_args($x, $depth + 1), array_slice($v, 0, 50));
  if (is_object($v)) { $o = new stdClass(); foreach (get_object_vars($v) as $k => $x) $o->$k = mcp_log_args($x, $depth + 1); return $o; }
  return $v;
}

function mcp_log(string $tool, object $args, bool $ok, string $summary): ?int {
  $pdo = db();
  mcp_schema($pdo);
  $changes = $GLOBALS['mcp_changes'] ? enc($GLOBALS['mcp_changes']) : null;
  $pdo->prepare('INSERT INTO auricity_mcp_log (at, tool, args, ok, summary, changes, ip) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([now_ms(), $tool, enc(mcp_log_args($args)), $ok ? 1 : 0, mb_substr($summary, 0, 480), $changes, client_ip()]);
  return (int)$pdo->lastInsertId();
}

// ---------------------------------------------------------------------------
// Data access (the connector acts as the Super Admin)
// ---------------------------------------------------------------------------
function mcp_record_change(string $key, ?string $id, $before, $after): void {
  $GLOBALS['mcp_changes'][] = ['key' => $key, 'id' => $id, 'before' => $before === MISSING ? null : $before, 'after' => $after];
}

/** Clean a value before it is stored: never store passwords or the admin PIN. */
function mcp_clean_for_store(string $key, $value) {
  if (kind_for_key($key)) return strip_secrets($value);
  if ($key === 'auricity_settings') return strip_private_settings($value);
  return $value;
}

/** @return array{0: array, 1: string} [items, state] state = saved | empty | default */
function mcp_list_get(string $key): array {
  if (collection_exists($key)) {
    $vals = array_map(fn($r) => $r['value'], records_list($key));
    return [kind_for_key($key) ? array_map('strip_secrets', $vals) : $vals, 'saved'];
  }
  $d = doc_get($key);
  if (is_array($d)) return [$d, $d ? 'saved' : 'empty'];
  return [[], 'default'];
}

function mcp_item_get(string $key, string $id) {
  [$items] = mcp_list_get($key);
  foreach ($items as $it) if (id_of($it) === $id) return $it;
  return null;
}

function mcp_item_put(string $key, object $item, $before): void {
  $id = id_of($item);
  if ($id === '') throw new McpError('Item has no id');
  if (!collection_exists($key)) {
    // Old style: the list was saved as one document. Move it to records first.
    $d = doc_get($key);
    $existing = is_array($d) ? array_values(array_filter($d, fn($x) => id_of($x) !== '')) : [];
    records_upsert($key, array_map(fn($v) => ['id' => id_of($v), 'value' => $v], array_reverse($existing)));
    db()->prepare('DELETE FROM auricity_kv WHERE k = ?')->execute([$key]);
  }
  $clean = mcp_clean_for_store($key, $item);
  records_upsert($key, [['id' => $id, 'value' => $clean]]);
  mcp_record_change($key, $id, $before, $clean);
}

function mcp_item_delete(string $key, string $id, $before): void {
  if (!collection_exists($key)) {
    $d = doc_get($key);
    if (is_array($d)) {
      doc_set($key, array_values(array_filter($d, fn($x) => id_of($x) !== $id)));
      mcp_record_change($key, $id, $before, null);
      return;
    }
  }
  records_delete($key, [$id]);
  if ($k = kind_for_key($key)) account_delete_by_ref($k, $id);
  mcp_record_change($key, $id, $before, null);
}

function mcp_doc_get(string $key) {
  if (collection_exists($key)) return mcp_list_get($key)[0];
  $d = doc_get($key);
  if ($d === MISSING) return MISSING;
  return $key === 'auricity_settings' ? strip_private_settings($d) : $d;
}

function mcp_doc_put(string $key, $value, $before): void {
  $clean = mcp_clean_for_store($key, $value);
  doc_set($key, $clean);
  mcp_record_change($key, null, $before, $clean);
}

/** RFC 7396 JSON merge patch: null removes a field, objects merge, everything else replaces. */
function merge_patch($target, $patch) {
  if (!is_object($patch)) return $patch;
  $t = is_object($target) ? clone $target : new stdClass();
  foreach (get_object_vars($patch) as $k => $v) {
    if ($v === null) unset($t->$k);
    else $t->$k = merge_patch(property_exists($t, $k) ? $t->$k : null, $v);
  }
  return $t;
}

/** Walk "a.b.3.c" into a value. Returns MISSING when the path does not exist. */
function path_get($v, string $path) {
  if ($path === '') return $v;
  foreach (explode('.', $path) as $p) {
    if (is_object($v) && property_exists($v, $p)) $v = $v->$p;
    elseif (is_array($v) && ctype_digit($p) && array_key_exists((int)$p, $v)) $v = $v[(int)$p];
    else return MISSING;
  }
  return $v;
}

/** Return a copy of $root with the value at $path replaced by $new. */
function path_set($root, string $path, $new) {
  if ($path === '') return $new;
  $parts = explode('.', $path);
  $head = array_shift($parts);
  $rest = implode('.', $parts);
  if (is_array($root)) {
    if (!ctype_digit($head) || !array_key_exists((int)$head, $root)) throw new McpError("Path not found at \"$head\"");
    $root[(int)$head] = path_set($root[(int)$head], $rest, $new);
    return $root;
  }
  $o = is_object($root) ? clone $root : new stdClass();
  if (!property_exists($o, $head) && $rest !== '') throw new McpError("Path not found at \"$head\"");
  $o->$head = path_set(property_exists($o, $head) ? $o->$head : null, $rest, $new);
  return $o;
}

/**
 * Make a value small enough to show: embedded photos (data: URLs) become a
 * short placeholder. Placeholders are refused when written back (see mcp_reject_placeholders).
 */
const MCP_PLACEHOLDER = '[embedded image';
function mcp_shrink($v, int $depth = 0) {
  if ($depth > 12) return $v;
  if (is_string($v)) {
    if (strncmp($v, 'data:', 5) === 0 && strlen($v) > 200) return MCP_PLACEHOLDER . ', ' . (int)round(strlen($v) * 0.75 / 1024) . ' KB — kept as it is]';
    return mb_strlen($v) > 6000 ? mb_substr($v, 0, 6000) . '…(long text cut, ' . mb_strlen($v) . ' characters)' : $v;
  }
  if (is_array($v)) return array_map(fn($x) => mcp_shrink($x, $depth + 1), $v);
  if (is_object($v)) { $o = new stdClass(); foreach (get_object_vars($v) as $k => $x) $o->$k = mcp_shrink($x, $depth + 1); return $o; }
  return $v;
}

function mcp_reject_placeholders($v): void {
  if (is_string($v)) {
    if (strncmp($v, MCP_PLACEHOLDER, strlen(MCP_PLACEHOLDER)) === 0) throw new McpError('Do not send back "[embedded image …]" placeholders: leave that field out of the change and the existing image stays.');
    if (strpos($v, '…(long text cut') !== false) throw new McpError('That text was cut when shown. Read it in smaller parts with a path before changing it.');
    return;
  }
  if (is_array($v) || is_object($v)) foreach ((array)$v as $x) mcp_reject_placeholders($x);
}

function to_obj($v): object {
  if (is_object($v)) return $v;
  if (is_array($v)) return (object)$v;
  return new stdClass();
}

function str_arg(object $a, string $k, int $max = 20000): ?string {
  if (!property_exists($a, $k) || $a->$k === null) return null;
  $v = $a->$k;
  if (is_array($v) || is_object($v)) throw new McpError("$k must be text");
  return mb_substr(trim(is_bool($v) ? ($v ? 'true' : 'false') : (string)$v), 0, $max);
}
function num_arg(object $a, string $k): ?float {
  if (!property_exists($a, $k) || $a->$k === null || $a->$k === '') return null;
  $v = $a->$k;
  if (is_string($v)) $v = str_replace([',', '₹', ' '], '', $v);
  if (!is_numeric($v)) throw new McpError("$k must be a number");
  return (float)$v;
}
function bool_arg(object $a, string $k): ?bool {
  if (!property_exists($a, $k) || $a->$k === null) return null;
  $v = $a->$k;
  if (is_bool($v)) return $v;
  return in_array(strtolower((string)$v), ['1', 'true', 'yes', 'haan', 'ha'], true);
}
function list_arg(object $a, string $k, int $max = 200): ?array {
  if (!property_exists($a, $k) || $a->$k === null) return null;
  $v = $a->$k;
  if (is_string($v)) $v = array_map('trim', preg_split('/[,\n]/', $v));
  if (!is_array($v)) throw new McpError("$k must be a list");
  return array_slice(array_values(array_filter(array_map(fn($x) => is_scalar($x) ? trim((string)$x) : '', $v), 'strlen')), 0, $max);
}

/** "₹ 65.00 L" style text, same as the admin panel. */
function price_display(float $val): string {
  if ($val <= 0) return 'Price on Request';
  if ($val >= 10000000) return '₹ ' . number_format($val / 10000000, 2) . ' Cr';
  if ($val >= 100000) return '₹ ' . number_format($val / 100000, 2) . ' L';
  return '₹ ' . inr_group((int)round($val));
}
function inr_group(int $n): string {
  $s = (string)abs($n);
  if (strlen($s) <= 3) return ($n < 0 ? '-' : '') . $s;
  $last3 = substr($s, -3);
  $rest = substr($s, 0, -3);
  $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
  return ($n < 0 ? '-' : '') . $rest . ',' . $last3;
}

function new_id(string $key, string $prefix): string {
  $base = $prefix . '-' . now_ms();
  $id = $base;
  for ($n = 1; mcp_item_get($key, $id) !== null; $n++) $id = $base . '-' . $n;
  return $id;
}

function slugify(string $s): string {
  $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
  return mb_substr($s !== '' ? $s : 'post-' . now_ms(), 0, 90);
}

// ---------------------------------------------------------------------------
// Photos
// ---------------------------------------------------------------------------
/** Turn a Google Drive / Dropbox share link into a direct download link. */
function direct_photo_url(string $url): string {
  if (preg_match('#drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:export=\w+&)?id=)([A-Za-z0-9_-]{10,})#', $url, $m)) {
    return 'https://drive.google.com/uc?export=download&id=' . $m[1];
  }
  if (preg_match('#^https://(www\.)?dropbox\.com/#', $url)) return preg_replace('/([?&])dl=0/', '$1dl=1', $url);
  return $url;
}

/** Refuse links to this server's own network (localhost, private ranges). */
function public_host_ok(string $host): bool {
  $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
  if (!$ips) return false;
  foreach ($ips as $ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
  }
  return true;
}

function fetch_photo(string $url): string {
  $url = direct_photo_url(trim($url));
  for ($hop = 0; $hop < 5; $hop++) {
    $p = parse_url($url);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['https', 'http'], true) || empty($p['host'])) throw new McpError("Not a web link: $url");
    if (!public_host_ok($p['host'])) throw new McpError("This link cannot be opened: $url");
    if (!function_exists('curl_init')) throw new McpError('Photo download is not available on this server (PHP curl missing). Use create_photo_upload_link instead.');
    $ch = curl_init($url);
    $data = '';
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_USERAGENT => 'AuricityWebsite/1.0', CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$data) {
        $data .= $chunk;
        return strlen($data) > MCP_MAX_PHOTO_BYTES ? 0 : strlen($chunk);
      },
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    if ($code >= 300 && $code < 400 && $loc !== '') { $url = $loc; continue; }
    if (strlen($data) > MCP_MAX_PHOTO_BYTES) throw new McpError('Photo is bigger than 15 MB: ' . $url);
    if ($code !== 200 || $data === '') throw new McpError("Could not download the photo (HTTP $code). Is the link public? $url");
    return $data;
  }
  throw new McpError("Too many redirects: $url");
}

/**
 * Check the bytes really are a photo, shrink very large photos, save under
 * /uploads and return the public URL ("/uploads/...").
 */
function save_photo_bytes(string $bytes): string {
  $info = @getimagesizefromstring($bytes);
  $types = [IMAGETYPE_JPEG => '.jpg', IMAGETYPE_PNG => '.png', IMAGETYPE_WEBP => '.webp', IMAGETYPE_GIF => '.gif'];
  if (!$info || !isset($types[$info[2]])) throw new McpError('That file is not a JPG, PNG, WebP or GIF photo.');
  $ext = $types[$info[2]];
  [$w, $h] = $info;
  if (function_exists('imagecreatefromstring') && $info[2] !== IMAGETYPE_GIF && (max($w, $h) > MCP_PHOTO_MAX_SIDE || strlen($bytes) > 1200 * 1024)) {
    $src = @imagecreatefromstring($bytes);
    if ($src) {
      if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) $src = jpeg_upright($src, $bytes);
      $sw = imagesx($src); $sh = imagesy($src);
      $scale = min(1, MCP_PHOTO_MAX_SIDE / max($sw, $sh));
      $nw = max(1, (int)round($sw * $scale)); $nh = max(1, (int)round($sh * $scale));
      $dst = imagecreatetruecolor($nw, $nh);
      if ($info[2] === IMAGETYPE_PNG || $info[2] === IMAGETYPE_WEBP) { imagealphablending($dst, false); imagesavealpha($dst, true); }
      imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
      ob_start();
      if ($info[2] === IMAGETYPE_PNG) { imagepng($dst, null, 7); }
      elseif ($info[2] === IMAGETYPE_WEBP && function_exists('imagewebp')) { imagewebp($dst, null, 82); }
      else { imagejpeg($dst, null, 82); $ext = '.jpg'; }
      $out = (string)ob_get_clean();
      imagedestroy($src); imagedestroy($dst);
      if ($out !== '' && strlen($out) < strlen($bytes)) $bytes = $out;
    }
  }
  $name = now_ms() . '-' . bin2hex(random_bytes(6)) . $ext;
  if (file_put_contents(upload_dir() . '/' . $name, $bytes) === false) throw new McpError('Could not save the photo on the server (uploads folder not writable).');
  return '/uploads/' . $name;
}

/** Phone photos carry their rotation in EXIF; apply it so the photo is upright. */
function jpeg_upright($img, string $bytes) {
  $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
  $o = (int)($exif['Orientation'] ?? 1);
  if ($o === 3) return imagerotate($img, 180, 0) ?: $img;
  if ($o === 6) return imagerotate($img, -90, 0) ?: $img;
  if ($o === 8) return imagerotate($img, 90, 0) ?: $img;
  return $img;
}

/** Download + save a list of photo links. Returns ['saved' => [urls], 'failed' => [msgs]]. */
function save_photos_from_urls(array $urls): array {
  $saved = []; $failed = [];
  foreach (array_slice($urls, 0, 25) as $u) {
    $u = trim((string)$u);
    if ($u === '') continue;
    if (preg_match('#^/uploads/[A-Za-z0-9._-]+$#', $u)) { $saved[] = $u; continue; }  // already on this site
    $own = site_base_url();
    if (strpos($u, $own . '/uploads/') === 0) { $saved[] = substr($u, strlen($own)); continue; }
    try { $saved[] = save_photo_bytes(fetch_photo($u)); }
    catch (McpError $e) { $failed[] = $e->getMessage(); }
  }
  return ['saved' => $saved, 'failed' => $failed];
}

// ---------------------------------------------------------------------------
// Photo upload page: a link the owner opens on the phone to send photos.
//   GET  /api/mcp-upload?t=<token>          → simple page
//   POST /api/mcp-upload?t=<token>          → one photo (raw body, Content-Type image/*)
// ---------------------------------------------------------------------------
function upload_link_id(): string {
  $v = verify_token((string)($_GET['t'] ?? ''));
  if (!$v || $v['role'] !== 'mcp_upload' || !preg_match('/^[a-f0-9]{16}$/', $v['sub'])) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:sans-serif;padding:24px"><h2>Link expired</h2><p>Ye photo upload link purana ho gaya hai. Claude se naya link maangiye.</p></body>';
    exit;
  }
  return $v['sub'];
}

function route_mcp_upload(string $method): void {
  $linkId = upload_link_id();
  $docKey = '_mcp_upload:' . $linkId;
  if ($method === 'POST') {
    if (!rate_hit('mcp-upload', 200, 3600000)) fail(429, 'Bahut zyada uploads. Thodi der baad try karein.');
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len <= 0) fail(400, 'Photo khaali hai.');
    if ($len > MCP_MAX_PHOTO_BYTES) fail(413, 'Photo 15 MB se badi hai.');
    $list = doc_get($docKey);
    $list = is_array($list) ? $list : [];
    if (count($list) >= 60) fail(400, 'Is link se 60 photos ho chuki hain. Claude se naya link maangiye.');
    $bytes = (string)file_get_contents('php://input', false, null, 0, MCP_MAX_PHOTO_BYTES + 1);
    try { $url = save_photo_bytes($bytes); } catch (McpError $e) { fail(400, $e->getMessage()); }
    $list[] = $url;
    doc_set($docKey, $list);
    respond(201, ['url' => $url, 'count' => count($list)]);
  }
  if ($method !== 'GET') fail(405, 'Not allowed');
  $list = doc_get($docKey);
  $count = is_array($list) ? count($list) : 0;
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: no-store');
  header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' blob: data:");
  header('X-Frame-Options: DENY');
  header('Referrer-Policy: no-referrer');
  echo str_replace('{{COUNT}}', (string)$count, MCP_UPLOAD_PAGE);
  exit;
}

const MCP_UPLOAD_PAGE = <<<'HTML'
<!doctype html>
<html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Auricity: photos bhejiye</title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#F7F8FA;color:#0F172A;margin:0;padding:24px}
.card{max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:24px}
h1{font-size:20px;margin:0 0 8px;color:#102B59}p{font-size:14px;line-height:1.5;color:#475569}
label.btn{display:block;text-align:center;background:#F2621E;color:#fff;font-weight:700;padding:14px;border-radius:14px;cursor:pointer;margin:16px 0}
input{display:none}#list{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px}
#list img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:10px}.msg{font-weight:700;color:#102B59}
.err{color:#b91c1c}
</style></head><body><div class="card">
<h1>Auricity: property photos bhejiye</h1>
<p>Neeche button dabakar phone se photos chuniye. Upload hone ke baad Claude ko chat mein likhiye: <b>"photos ho gayi"</b>.</p>
<label class="btn">Photos chuniye<input id="f" type="file" accept="image/*" multiple></label>
<div class="msg" id="s">Abhi tak {{COUNT}} photo aa chuki hain.</div>
<div id="list"></div></div>
<script>
const f=document.getElementById('f'),s=document.getElementById('s'),list=document.getElementById('list');
f.addEventListener('change',async()=>{
  const files=[...f.files];let done=0,bad=0,total=0;
  for(const file of files){
    s.textContent='Upload ho raha hai: '+(done+bad+1)+' / '+files.length;
    try{
      const r=await fetch(location.href,{method:'POST',headers:{'Content-Type':file.type||'image/jpeg'},body:file});
      const d=await r.json().catch(()=>({}));
      if(!r.ok){bad++;const p=document.createElement('p');p.className='err';p.textContent=file.name+': '+(d.error||'nahi hua');list.before(p);continue;}
      done++;total=d.count;const img=document.createElement('img');img.src=URL.createObjectURL(file);list.appendChild(img);
    }catch(e){bad++;}
  }
  s.textContent=done+' photo upload ho gayi'+(bad?(', '+bad+' nahi hui'):'')+'. Total: '+total+'. Ab Claude ko bata dijiye.';
  f.value='';
});
</script></body></html>
HTML;
