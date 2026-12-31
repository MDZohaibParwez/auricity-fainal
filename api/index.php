<?php
// AURICITY API — single entry point for every /api/* request.
// Apache/LiteSpeed rewrite (see the site's .htaccess) sends /api/... here.
declare(strict_types=1);

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/storage.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/policy.php';
require __DIR__ . '/lib/packages.php';
require __DIR__ . '/lib/store.php';
require __DIR__ . '/lib/ai.php';
require __DIR__ . '/lib/share.php';
require __DIR__ . '/lib/social.php';
require __DIR__ . '/lib/payments.php';

set_exception_handler(function (Throwable $e) {
  error_log('[auricity] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
  $db = $e instanceof PDOException || strpos($e->getMessage(), 'Database is not configured') !== false;
  if (!headers_sent()) {
    http_response_code($db ? 503 : 500);
    header('Content-Type: application/json; charset=utf-8');
  }
  echo json_encode(['error' => $db ? 'Database is not reachable. Check api/config.php' : 'Server error']);
});

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$path = '/' . trim(preg_replace('#^.*?/api(?=/|$)#', '', $path), '/');
$seg = array_values(array_filter(explode('/', $path), 'strlen'));
$seg = array_map('rawurldecode', $seg);
$route = "$method /" . implode('/', $seg);

// ---- health (no DB needed to answer) --------------------------------------
if ($route === 'GET /health') {
  $db = 'ok';
  try { db()->query('SELECT 1'); } catch (Throwable $e) { $db = 'error'; }
  respond(200, ['status' => 'ok', 'service' => 'Auricity PropTech Engine', 'runtime' => 'php ' . PHP_VERSION,
    'storage' => 'mysql', 'db' => $db, 'hasGeminiKey' => gemini_key() !== '', 'aiProviders' => ai_provider_names(), 'storagePersistent' => true,
    // true when the login header reaches PHP (send any value to test the server setup)
    'authHeaderSeen' => ($_SERVER['HTTP_X_AURICITY_AUTH'] ?? '') !== '',
    'uploadLimit' => ini_get('post_max_size')]
    + ((($_GET['ai'] ?? '') === '1') ? ['aiCheck' => ai_live_check()] : []));
}

// ---- listing packages (public price list) ------------------------------------------
if ($route === 'GET /packages') route_packages();
if (($seg[0] ?? '') === 'packages') route_packages_admin($method, $seg);

// ---- online payment + GST invoices --------------------------------------------------
if (($seg[0] ?? '') === 'payments') route_payments($method, $seg);

// ---- store ------------------------------------------------------------------
if (($seg[0] ?? '') === 'store' && isset($seg[1])) {
  if (count($seg) === 2 && $method === 'GET') route_store_get($seg[1]);
  if (count($seg) === 2 && $method === 'PUT') route_store_put($seg[1]);
  if (count($seg) === 3 && $method === 'DELETE') route_store_delete($seg[1], $seg[2]);
}

// ---- auth -------------------------------------------------------------------
if (($seg[0] ?? '') === 'auth' && isset($seg[1], $seg[2])) {
  if ($seg[1] === 'admin') {
    if ($route === 'POST /auth/admin/login') route_admin_login();
    if ($route === 'POST /auth/admin/change-pin') route_admin_change_pin();
    if ($route === 'GET /auth/admin/check') respond(200, ['admin' => principal()['admin']]);
  } elseif (in_array($seg[1], ['broker', 'affiliate', 'user'], true) && $method === 'POST' && count($seg) === 3) {
    if ($seg[2] === 'register') route_account_register($seg[1]);
    if ($seg[2] === 'login') route_account_login($seg[1]);
    if ($seg[2] === 'change-password') route_account_change_password($seg[1]);
  }
}

// ---- contact messages -----------------------------------------------------------
if ($route === 'POST /contact/messages') route_contact_post();
if ($route === 'GET /contact/messages') route_contact_list();
if (($seg[0] ?? '') === 'contact' && ($seg[1] ?? '') === 'messages' && isset($seg[2])) {
  if ($method === 'PATCH') route_contact_patch($seg[2]);
  if ($method === 'DELETE') route_contact_delete($seg[2]);
}

// ---- broker documents ---------------------------------------------------------
if ($route === 'POST /broker/documents') route_doc_upload();
if (($seg[0] ?? '') === 'broker' && ($seg[1] ?? '') === 'documents' && isset($seg[2]) && $method === 'GET') route_doc_get($seg[2]);

// ---- admin --------------------------------------------------------------------------
if ($route === 'GET /admin/backup') route_backup();
if ($route === 'POST /admin/restore') route_restore();
if ($route === 'POST /admin/reset-content') route_reset_content();
if ($route === 'POST /media') route_media_upload();

// ---- Claude connector (MCP server) -------------------------------------------------
// /api/mcp/<connector-key>  or  /api/mcp + "Authorization: Bearer <connector-key>"
if (($seg[0] ?? '') === 'mcp' && count($seg) <= 2) {
  require_once __DIR__ . '/lib/mcp.php';
  route_mcp($method, $seg[1] ?? null);
}
// Private photo upload page for the owner's phone (link made by the connector).
if ($route === 'GET /mcp-upload' || $route === 'POST /mcp-upload') {
  require_once __DIR__ . '/lib/mcp.php';
  route_mcp_upload($method);
}

// ---- social videos (raw clips -> edited reel -> all platforms) ----------------------
if (($seg[0] ?? '') === 'social') route_social($method, $seg);
if ($route === 'GET /video-upload' || $route === 'POST /video-upload') route_social_upload($method);

// ---- AI -----------------------------------------------------------------------------
if ($route === 'POST /ai/valuation') route_ai_valuation();
if ($route === 'POST /ai/enhance-listing') route_ai_enhance_listing();
if ($route === 'POST /ai/home-editor') route_ai_home_editor();

fail(404, 'Not found');
