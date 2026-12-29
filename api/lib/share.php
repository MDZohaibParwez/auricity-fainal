<?php
// Link previews. WhatsApp, Facebook, Google and others read the page without
// running the website's JavaScript, so /properties/... and /projects/... are
// served through here: the same index.html, with this listing's name, price,
// text and photo in the <head>. Anything unexpected falls back to the plain page.
declare(strict_types=1);

function slug_words($v): string {
  $s = strtolower((string)($v ?? ''));
  return trim((string)preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

/** Same address rule as src/utils/listingUrl.ts. */
function listing_path(object $v, string $kind): string {
  $id = id_of($v);
  $bhk = (int)(get($v, 'bhk') ?: get($v, 'bedrooms') ?: 0);
  $parts = $kind === 'project'
    ? [slug_words(get($v, 'name') ?: get($v, 'title')), slug_words(get($v, 'locality'))]
    : [$bhk ? "$bhk-bhk" : '', slug_words(get($v, 'propertyType')), get($v, 'listingType') === 'rent' ? 'for-rent' : '', slug_words(get($v, 'locality'))];
  $slug = rtrim(substr(implode('-', array_filter($parts, 'strlen')), 0, 80), '-');
  return ($kind === 'project' ? '/projects/' : '/properties/') . rawurlencode($slug !== '' ? "$slug-$id" : $id);
}

function find_listing(string $kind, string $key): ?object {
  $store = $kind === 'project' ? 'auricity_projects' : 'auricity_properties';
  $items = array_map(fn($r) => $r['value'], records_list($store));
  if (!$items) { $d = doc_get($store); $items = is_array($d) ? $d : []; }
  $public = policies()[$store]['publicFilter'];
  $nobody = ['admin' => false, 'brokerId' => null, 'affiliateId' => null, 'affiliateCode' => null, 'userId' => null];
  foreach ([false, true] as $byEnd) foreach ($items as $v) {
    $id = is_object($v) ? id_of($v) : '';
    if ($id === '' || !($byEnd ? substr($key, -strlen($id) - 1) === "-$id" : $key === $id)) continue;
    return $public($v, $nobody) ? $v : null;   // hidden / pending listings give nothing away
  }
  return null;
}

function share_html(string $html, string $title, string $desc, string $url, string $image): string {
  $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
  $html = preg_replace('#<meta name="description"[^>]*>#', '', $html, 1);
  $tags = "<title>{$e($title)}</title>\n<meta name=\"description\" content=\"{$e($desc)}\" />\n<link rel=\"canonical\" href=\"{$e($url)}\" />\n"
    . "<meta property=\"og:type\" content=\"website\" />\n<meta property=\"og:site_name\" content=\"Auricity\" />\n<meta property=\"og:title\" content=\"{$e($title)}\" />\n"
    . "<meta property=\"og:description\" content=\"{$e($desc)}\" />\n<meta property=\"og:url\" content=\"{$e($url)}\" />\n"
    . ($image !== '' ? "<meta property=\"og:image\" content=\"{$e($image)}\" />\n<meta name=\"twitter:card\" content=\"summary_large_image\" />\n" : '');
  return str_replace('</head>', $tags . '</head>', $html);
}

/** The owner's policies (api/content/policies.json); text saved in Admin → Pages Content → Legal wins. */
function policy_pages(): array {
  $all = json_decode((string)file_get_contents(__DIR__ . '/../content/policies.json'), true) ?: [];
  $saved = doc_get('auricity_cms_pages');
  foreach ($all as $k => $p) if (trim((string)($t = get($saved, 'legal', 'sections', $k, 'bodyText'))) !== '') $all[$k]['body'] = (string)$t;
  return $all;
}
/** Same marks as the website's RichText: "## " headings, "- " points, **bold**. */
function policy_html(array $p): string {
  $in = fn(string $s) => preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
  $out = '<main style="max-width:56rem;margin:2rem auto;padding:0 1rem"><p>AURICITY DEVELOPERS</p><h1>' . $in($p['title']) . '</h1><p>' . $in($p['subtitle']) . '</p><p>Effective date: ' . $in($p['effectiveDate']) . '</p><p>Website: https://www.auricity.com</p>';
  foreach (preg_split('/\n{2,}/', str_replace("\r", '', $p['body'])) as $block) {
    $ul = false;
    foreach (explode("\n", trim($block)) as $l) {
      $li = preg_match('/^[-•*]\s+(.*)$/u', $l, $m);
      if ($ul && !$li) { $out .= '</ul>'; $ul = false; }
      if ($li) { $out .= ($ul ? '' : '<ul>') . '<li>' . $in($m[1]) . '</li>'; $ul = true; }
      elseif (preg_match('/^#{1,3}\s+(.*)$/', $l, $m)) $out .= '<h2>' . $in($m[1]) . '</h2>';
      elseif (trim($l) !== '') $out .= '<p>' . $in($l) . '</p>';
    }
    if ($ul) $out .= '</ul>';
  }
  return $out . '</main>';
}

function route_share(string $indexFile): void {
  $html = (string)@file_get_contents($indexFile);
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: no-cache');
  try {
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    if (preg_match('#^/(properties|projects)/([^/]+)/?$#', $path, $m)) {
      $kind = $m[1] === 'projects' ? 'project' : 'property';
      if ($v = find_listing($kind, rawurldecode($m[2]))) {
        $base = rtrim((string)(config()['site_url'] ?? ''), '/') ?: 'https://' . preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'auricity.com'));
        $price = (string)(get($v, 'priceDisplay') ?: get($v, 'priceRange') ?: '');
        $bits = array_filter([$price, (string)get($v, 'locality'), '0% Brokerage'], 'strlen');
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[#*_>`]+/', ' ', (string)get($v, 'description'))));
        $img = (string)(images_of($v)[0] ?? '');
        if (strpos($img, '/') === 0) $img = $base . $img; elseif (strpos($img, 'http') !== 0) $img = '';
        $html = share_html($html, (string)(get($v, 'title') ?: get($v, 'name')) . ' | Auricity', mb_substr(implode(' • ', $bits) . ($text !== '' ? ' — ' . $text : ''), 0, 200), $base . listing_path($v, $kind), $img);
      }
    }
    foreach (preg_match('#^/[a-z-]+/?$#', $path) ? policy_pages() : [] as $p) {
      if ($p['path'] !== rtrim($path, '/')) continue;
      $base = rtrim((string)(config()['site_url'] ?? ''), '/') ?: 'https://auricity.com';
      $html = share_html($html, $p['title'] . ' | Auricity', $p['subtitle'], $base . $p['path'], '');
      // Replaced by the website itself as soon as it has loaded.
      $html = preg_replace_callback('#(<div id="root"[^>]*>)</div>#', fn($m) => $m[1] . policy_html($p) . '</div>', $html, 1);
    }
  } catch (Throwable $e) { error_log('[auricity share] ' . $e->getMessage()); }
  echo $html;
  exit;
}
