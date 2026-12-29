<?php
// Local development only: emulates the production .htaccess for `php -S`.
//   php -S 127.0.0.1:8080 scripts/php-dev-router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__);
if (preg_match('#^/api(/|$)#', $path)) { require $root . '/api/index.php'; return; }
if (preg_match('#^/((properties|projects)/[^/]+|privacy-policy|terms-and-conditions|refund-policy)/?$#', $path)) { require $root . '/api/page.php'; return; }
$dist = $root . '/dist';
$uploads = getenv('UPLOAD_DIR') ?: $root . '/uploads';
if (strpos($path, '/uploads/') === 0 && is_file($uploads . substr($path, 8))) {
  $f = $uploads . substr($path, 8);
  header('Content-Type: ' . (mime_content_type($f) ?: 'application/octet-stream'));
  readfile($f); return;
}
if ($path !== '/' && is_file($dist . $path)) {
  $types = ['js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'json' => 'application/json'];
  $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
  header('Content-Type: ' . ($types[$ext] ?? (mime_content_type($dist . $path) ?: 'application/octet-stream')));
  readfile($dist . $path); return;
}
header('Content-Type: text/html; charset=utf-8');
readfile($dist . '/index.html');
