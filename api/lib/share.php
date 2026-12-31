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

/** Fixed pages that belong in Google: path => [cms page, title, description, heading]. The website itself reads the same file. */
function seo_pages(): array {
  static $P = null;
  return $P ??= (json_decode((string)@file_get_contents(__DIR__ . '/page_seo.json'), true) ?: []);
}
/** Texts that came with the website and are not true or not useful: the better default is used until somebody writes a new one. */
function seo_old_text(string $t): bool {
  foreach (['1000+', 'Auricity - 0% Brokerage | 100% Trust', 'New RERA Registered Residential', 'Explore ready-to-move and under', 'Properties for Sale & Rent in Chh', 'Exclusive Real Estate Offers', 'Save lakhs', 'Doorstep Real Estate', 'Book 30-Year',
    'MahaRERA Registered Real Estate Brokers in', 'Find certified real', 'Sambhajinagar Real Estate News, RERA', 'Read the latest property', 'About Us — Auricity', 'Founded in 2023, Auricity', 'Contact Auricity — Support', 'Get in touch with our', 'Terms of Service, Privacy', 'Review legal terms', 'Find 100% verified direct', 'Auricity — Direct Real'] as $o) if (strpos($t, $o) !== false) return true;
  return $t === '';
}
function plain_text($v, int $max = 200): string {
  $t = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[#*_>`|]+/', ' ', (string)preg_replace('/\[([^\]\n]+)\]\([^\s)]+\)/', '$1', strip_tags((string)$v)))));
  if (mb_strlen($t) <= $max) return $t;
  $c = mb_substr($t, 0, $max - 1); $k = mb_strrpos($c, ' ');
  return ($k > $max * .6 ? mb_substr($c, 0, $k) : $c) . '…';
}
function public_items(string $store): array {
  $items = array_map(fn($r) => $r['value'], records_list($store));
  if (!$items) { $d = doc_get($store); $items = is_array($d) ? $d : []; }
  $f = policies()[$store]['publicFilter'] ?? null;
  $nobody = ['admin' => false, 'brokerId' => null, 'affiliateId' => null, 'affiliateCode' => null, 'userId' => null];
  return array_values(array_filter($items, fn($v) => is_object($v) && id_of($v) !== '' && (!$f || $f($v, $nobody))));
}
function blog_path(object $b): string { return '/blogs/' . rawurlencode((string)(get($b, 'slug') ?: id_of($b))); }
function site_origin(): string {
  return rtrim((string)(config()['site_url'] ?? ''), '/') ?: 'https://' . preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'auricity.com'));
}
function full_url(string $u): string { return strpos($u, '/') === 0 ? site_origin() . $u : (strpos($u, 'http') === 0 ? $u : ''); }

/** Facts for search engines (schema.org). Only what the listing really says. */
function json_ld(array $d): string {
  $clean = function ($x) use (&$clean) { if (!is_array($x)) return $x; $x = array_map($clean, $x); return array_filter($x, fn($y) => $y !== null && $y !== '' && $y !== []); };
  return '<script type="application/ld+json">' . json_encode($clean($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . "</script>\n";
}
function crumbs(array $c): array {
  $n = 0;
  return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(function ($x) use (&$n) { return ['@type' => 'ListItem', 'position' => ++$n, 'name' => $x[0], 'item' => site_origin() . $x[1]]; }, $c)];
}
/** Readable text and real links for visitors and search engines that do not run JavaScript. */
function no_js(string $html, string $head, string $text, array $links): string {
  $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $li = ''; foreach ($links as [$u, $n]) if (trim((string)$n) !== '') $li .= "<li><a href=\"{$e($u)}\">{$e($n)}</a></li>";
  return str_replace('</body>', "<noscript><main><h1>{$e($head)}</h1><p>{$e($text)}</p>" . ($li !== '' ? "<ul>$li</ul>" : '') . "</main></noscript>\n</body>", $html);
}
function listing_name(object $v): string { return (string)(get($v, 'title') ?: get($v, 'name')); }
/** A property title often is a slogan. Google needs what it is and where: "4 BHK Bungalow for sale in Satara Parisar". */
function listing_search_title(object $v, string $kind): string {
  $own = trim((string)get($v, 'seoTitle')); if ($own !== '') return $own;
  $area = trim((string)preg_replace('/^.*,\s*/', '', (string)get($v, 'locality')));
  if ($kind === 'project') return trim(listing_name($v) . ($area !== '' ? ", $area" : '')) . ', Chhatrapati Sambhajinagar | Auricity';
  $bhk = (int)(get($v, 'bhk') ?: get($v, 'bedrooms') ?: 0); $type = trim((string)get($v, 'propertyType'));
  if ($type === '') return listing_name($v) . ' | Auricity';
  $price = trim((string)get($v, 'priceDisplay'));
  return ($bhk ? "$bhk BHK " : '') . $type . (get($v, 'listingType') === 'rent' ? ' for rent' : ' for sale') . ' in ' . ($area !== '' ? $area : 'Chhatrapati Sambhajinagar') . ($price !== '' ? ", $price" : '') . ' | Auricity';
}

function route_robots(): void {
  header('Content-Type: text/plain; charset=utf-8');
  echo "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /video-upload\nDisallow: /mcp-upload\n\nSitemap: " . site_origin() . "/sitemap.xml\n";
  exit;
}
/** Which properties belong on which category page. */
function category_filters(): array {
  return ['/rentals' => fn($v) => get($v, 'listingType') === 'rent', '/plots' => fn($v) => stripos((string)get($v, 'propertyType'), 'plot') !== false, '/commercial' => fn($v) => stripos(get($v, 'category') . get($v, 'propertyType'), 'commercial') !== false, '/pgs' => fn($v) => stripos((string)get($v, 'propertyType'), 'pg') !== false];
}
function route_sitemap(): void {
  header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: no-cache');
  $rows = [];
  $day = function ($v) { foreach (['updatedAt', 'publishAt', 'publishedAt', 'createdAt'] as $f) if (($t = strtotime((string)get($v, $f))) && $t <= time() + 86400) return gmdate('Y-m-d', $t); return ''; };
  // A category, offer or guide page with nothing on it yet is not offered to Google.
  $props = public_items('auricity_properties'); $empty = [];
  foreach (category_filters() as $p => $f) if (!array_filter($props, $f)) $empty[] = $p;
  if (!public_items('auricity_cms_blogs')) array_push($empty, '/knowledge-hub', '/knowledge-hub/buyers-guide', '/knowledge-hub/trends-news');
  if (!public_items('auricity_offers')) $empty[] = '/offers';
  foreach (array_keys(seo_pages()) as $p) if (!in_array($p, $empty, true)) $rows[] = [$p, '', ''];
  foreach ([['auricity_properties', 'property'], ['auricity_projects', 'project']] as [$k, $kind]) foreach (public_items($k) as $v) $rows[] = [listing_path($v, $kind), $day($v), full_url((string)(images_of($v)[0] ?? ''))];
  foreach (public_items('auricity_cms_blogs') as $b) $rows[] = [blog_path($b), $day($b), full_url((string)get($b, 'coverImage'))];
  $x = fn($s) => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
  echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:image=\"http://www.google.com/schemas/sitemap-image/1.1\">\n";
  foreach ($rows as [$p, $d, $i]) echo '<url><loc>' . $x(site_origin() . $p) . '</loc>' . ($d !== '' ? "<lastmod>$d</lastmod>" : '') . ($i !== '' ? '<image:image><image:loc>' . $x($i) . '</image:loc></image:image>' : '') . "</url>\n";
  echo "</urlset>\n";
  exit;
}

function share_html(string $html, string $title, string $desc, string $url, string $image, string $more = ''): string {
  $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
  $html = preg_replace('#<meta name="description"[^>]*>#', '', $html, 1);
  $tags = "<title>{$e($title)}</title>\n<meta name=\"description\" content=\"{$e($desc)}\" />\n<link rel=\"canonical\" href=\"{$e($url)}\" />\n"
    . "<meta property=\"og:type\" content=\"website\" />\n<meta property=\"og:site_name\" content=\"Auricity\" />\n<meta property=\"og:title\" content=\"{$e($title)}\" />\n"
    . "<meta property=\"og:description\" content=\"{$e($desc)}\" />\n<meta property=\"og:url\" content=\"{$e($url)}\" />\n"
    . ($image !== '' ? "<meta property=\"og:image\" content=\"{$e($image)}\" />\n<meta name=\"twitter:card\" content=\"summary_large_image\" />\n" : '') . $more;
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
  $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
  if ($path === '/robots.txt') route_robots();
  if ($path === '/sitemap.xml') { try { route_sitemap(); } catch (Throwable $e) { http_response_code(503); header('Retry-After: 600'); error_log('[auricity sitemap] ' . $e->getMessage()); exit; } }
  $html = (string)@file_get_contents($indexFile);
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: no-cache');
  try { $html = seo_page_html($html, rtrim($path, '/') ?: '/'); }
  catch (Throwable $e) { error_log('[auricity share] ' . $e->getMessage()); }
  echo $html;
  exit;
}

function seo_page_html(string $html, string $path): string {
  $o = site_origin();
  if (preg_match('#^/(properties|projects)/([^/]+)$#', $path, $m)) {
    $kind = $m[1] === 'projects' ? 'project' : 'property';
    $v = find_listing($kind, rawurldecode($m[2]));
    if (!$v) return share_noindex($html);
    $price = (string)(get($v, 'priceDisplay') ?: get($v, 'priceRange') ?: '');
    $bits = array_filter([$price, (string)get($v, 'locality'), '0% Brokerage'], 'strlen');
    $text = plain_text(get($v, 'description'), 4000); $url = $o . listing_path($v, $kind);
    $desc = trim((string)get($v, 'metaDescription')) ?: plain_text(implode(' • ', $bits) . ($text !== '' ? ' — ' . $text : ''), 200);
    $imgs = array_values(array_filter(array_map(fn($u) => is_string($u) ? full_url($u) : '', images_of($v))));
    $title = listing_search_title($v, $kind); $area = (float)(get($v, 'carpetArea') ?: get($v, 'builtupArea')); $num = (float)get($v, $kind === 'project' ? 'minPrice' : 'price');
    $home = ['@type' => 'Residence', 'name' => listing_name($v), 'address' => ['@type' => 'PostalAddress', 'streetAddress' => (string)(get($v, 'address') ?: get($v, 'locality')), 'addressLocality' => 'Chhatrapati Sambhajinagar', 'addressRegion' => 'Maharashtra', 'addressCountry' => 'IN'],
      'numberOfBedrooms' => $kind === 'property' ? ((int)get($v, 'bedrooms') ?: null) : null, 'numberOfBathroomsTotal' => $kind === 'property' ? ((int)get($v, 'bathrooms') ?: null) : null, 'floorSize' => $kind === 'property' && $area ? ['@type' => 'QuantitativeValue', 'value' => $area, 'unitCode' => 'FTK'] : null];
    $offer = $num ? ($kind === 'project' ? ['@type' => 'AggregateOffer', 'priceCurrency' => 'INR', 'lowPrice' => $num, 'highPrice' => (float)get($v, 'maxPrice') ?: null] : ['@type' => 'Offer', 'priceCurrency' => 'INR', 'price' => $num]) : null;
    $ld = json_ld(['@context' => 'https://schema.org', '@graph' => [['@type' => 'RealEstateListing', 'name' => preg_replace('/ \| Auricity$/', '', $title), 'url' => $url, 'description' => $desc, 'datePosted' => substr((string)get($v, 'createdAt'), 0, 10), 'image' => array_slice($imgs, 0, 6), 'about' => $home, 'offers' => $offer],
      crumbs([['Auricity', '/'], [$kind === 'project' ? 'Projects' : 'Properties', $kind === 'project' ? '/projects' : '/properties'], [listing_name($v), listing_path($v, $kind)]])]]);
    return no_js(share_html($html, $title, $desc, $url, $imgs[0] ?? '', $ld), preg_replace('/ \| Auricity$/', '', $title), listing_name($v) . '. ' . $price . '. ' . $text, [['/properties', 'All properties'], ['/projects', 'All projects'], ['/contact', 'Contact']]);
  }
  if (preg_match('#^/blogs/([^/]+)$#', $path, $m)) {
    $key = rawurldecode($m[1]); $b = null; $all = public_items('auricity_cms_blogs');
    foreach ($all as $x) if ((string)get($x, 'slug') === $key || id_of($x) === $key) { $b = $x; break; }
    if (!$b) return share_noindex($html);
    $title = trim((string)get($b, 'seoTitle')) ?: get($b, 'title') . ' | Auricity'; $url = $o . blog_path($b);
    $desc = trim((string)get($b, 'metaDescription')) ?: plain_text(get($b, 'excerpt') ?: get($b, 'content'), 160); $img = full_url((string)get($b, 'coverImage'));
    $ld = json_ld(['@context' => 'https://schema.org', '@graph' => [['@type' => 'BlogPosting', 'headline' => (string)get($b, 'title'), 'description' => $desc, 'image' => $img, 'url' => $url, 'mainEntityOfPage' => $url, 'datePublished' => (string)get($b, 'publishedAt'), 'dateModified' => (string)(get($b, 'updatedAt') ?: get($b, 'publishedAt')),
      'author' => ['@type' => 'Organization', 'name' => 'Auricity', 'url' => $o], 'publisher' => ['@type' => 'Organization', 'name' => 'Auricity', 'url' => $o]], crumbs([['Auricity', '/'], ['Guides', '/knowledge-hub'], [(string)get($b, 'title'), blog_path($b)]])]]);
    return no_js(share_html($html, $title, $desc, $url, $img, $ld), (string)get($b, 'title'), plain_text(get($b, 'content'), 20000), array_map(fn($x) => [blog_path($x), get($x, 'title')], array_slice($all, 0, 12)));
  }
  foreach (preg_match('#^/[a-z-]+$#', $path) ? policy_pages() : [] as $p) {
    if ($p['path'] !== $path) continue;
    [, $title, $desc] = seo_pages()[$path];
    // The whole policy is in the page itself; the website replaces it as soon as it has loaded.
    return preg_replace_callback('#(<div id="root"[^>]*>)</div>#', fn($m) => $m[1] . policy_html($p) . '</div>', share_html($html, $title, $desc, $o . $path, ''), 1);
  }
  $alias = ['/home' => '/', '/blogs' => '/knowledge-hub'];
  $page = $alias[$path] ?? $path; $P = seo_pages();
  if (isset($P[$page])) {
    [$cms, $title, $desc, $h1] = $P[$page];
    if ($cms && is_object($doc = doc_get('auricity_cms_pages'))) {
      foreach (['metaTitle' => &$title, 'metaDescription' => &$desc] as $f => &$t) { $s = trim((string)get($doc, $cms, $f)); if (!seo_old_text($s)) $t = $s; }
      unset($t);
    }
    $links = []; $img = '';
    $props = public_items('auricity_properties'); $projs = public_items('auricity_projects');
    $is = category_filters();
    if (in_array($page, ['/', '/properties'], true) || isset($is[$page])) foreach (isset($is[$page]) ? array_filter($props, $is[$page]) : $props as $v) $links[] = [listing_path($v, 'property'), preg_replace('/ \| Auricity$/', '', listing_search_title($v, 'property'))];
    if (in_array($page, ['/', '/projects'], true)) foreach ($projs as $v) $links[] = [listing_path($v, 'project'), preg_replace('/ \| Auricity$/', '', listing_search_title($v, 'project'))];
    if ($page === '/' || strpos($page, '/knowledge-hub') === 0) foreach (array_slice(public_items('auricity_cms_blogs'), 0, 50) as $b) $links[] = [blog_path($b), (string)get($b, 'title')];
    foreach ($P as $u => $q) if ($u !== $page) $links[] = [$u, $q[3]];
    foreach (array_merge($props, $projs) as $v) if (is_string($i = images_of($v)[0] ?? null)) { $img = full_url($i); break; }
    $ld = '';
    // Google Search Console: the code of its "HTML tag" method, kept in settings as googleSiteVerification.
    if ($page === '/' && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $gv = trim((string)get(doc_get('auricity_settings'), 'googleSiteVerification')))) $ld = "<meta name=\"google-site-verification\" content=\"$gv\" />\n";
    if ($page === '/' || $page === '/contact' || $page === '/about') {
      $set = doc_get('auricity_settings');
      $ld .= json_ld(['@context' => 'https://schema.org', '@graph' => [['@type' => 'RealEstateAgent', '@id' => "$o/#company", 'name' => 'Auricity', 'url' => $o, 'image' => $img, 'telephone' => (string)get($set, 'supportPhone'), 'email' => (string)get($set, 'supportEmail'),
        'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Chhatrapati Sambhajinagar', 'addressRegion' => 'Maharashtra', 'postalCode' => '431005', 'addressCountry' => 'IN'], 'areaServed' => 'Chhatrapati Sambhajinagar (Aurangabad)'], ['@type' => 'WebSite', 'name' => 'Auricity', 'url' => $o]]]);
    }
    return no_js(share_html($html, $title, $desc, $o . $page, $img, $ld), $h1, $desc, $links);
  }
  // Single realtor, service and offer pages: own title, own address. Everything else (logins, dashboards) stays out of Google.
  if (preg_match('#^/(realtors|services|offers)/([^/]+)$#', $path, $m)) {
    $n = ucwords(trim(str_replace(['srv-', '-', '_'], ['', ' ', ' '], rawurldecode($m[2]))));
    $q = $P['/' . $m[1]];
    return share_html($html, "$n, Chhatrapati Sambhajinagar | Auricity", "$n. " . $q[2], $o . $path, '');
  }
  return share_noindex($html);
}
function share_noindex(string $html): string { return str_replace('</head>', "<meta name=\"robots\" content=\"noindex\" />\n</head>", $html); }
