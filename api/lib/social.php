<?php
// Social videos: raw clips in → edited reel → Facebook, Instagram, YouTube, Google Business Profile.
//
//   1. Admin (or the owner on a private phone link) uploads raw clips / photos to a video job.
//   2. The editor (scripts/video-worker, run by GitHub Actions or any computer) asks for the next
//      job with its worker key, edits it and sends the finished film back.
//   3. The film gets the next free posting time. When it is due, the site calls one webhook
//      (a Zapier workflow, see integrations/), which posts it and reports the links back.
//
// Nothing here is visible to visitors: every route needs the admin login, a private upload
// link, the worker key or the job's own callback token.
declare(strict_types=1);

const SOCIAL_KEY = 'auricity_social_videos';
const SOCIAL_SETTINGS = '_social_settings';
const SOCIAL_PLATFORMS = ['facebook', 'instagram', 'youtube', 'google'];
const SOCIAL_CHUNK_MAX = 16 * 1024 * 1024;
const SOCIAL_TYPES = ['mp4' => 'video', 'mov' => 'video', 'm4v' => 'video', 'webm' => 'video', 'jpg' => 'photo', 'jpeg' => 'photo', 'png' => 'photo', 'webp' => 'photo'];

function social_settings(): object {
  $d = doc_get(SOCIAL_SETTINGS);
  $def = ['autoPost' => true, 'platforms' => SOCIAL_PLATFORMS, 'days' => [1, 2, 3, 4, 5], 'time' => '18:30', 'seconds' => 34,
    'facebookPageId' => '', 'instagramId' => '', 'googleLocation' => '', 'webhookUrl' => '', 'workerKeyHash' => '', 'workerSeenAt' => 0];
  return (object)array_merge($def, is_object($d) ? get_object_vars($d) : []);
}
function social_settings_save(array $fields): object {
  $s = social_settings();
  foreach ($fields as $k => $v) $s->$k = $v;
  doc_set(SOCIAL_SETTINGS, $s);
  return $s;
}
/** What the admin panel and Claude may see: never the webhook address or the key. */
function social_settings_public(): array {
  $s = get_object_vars(social_settings());
  $s['webhookSet'] = $s['webhookUrl'] !== '';
  $s['workerKeySet'] = $s['workerKeyHash'] !== '';
  $s['workerOnline'] = $s['workerSeenAt'] > now_ms() - 3 * 3600000;
  unset($s['webhookUrl'], $s['workerKeyHash']);
  return $s;
}
function social_settings_update(object $b): array {
  $new = [];
  if (isset($b->autoPost)) $new['autoPost'] = (bool)$b->autoPost;
  if (is_array($b->platforms ?? null)) $new['platforms'] = array_values(array_intersect(SOCIAL_PLATFORMS, $b->platforms));
  if (is_array($b->days ?? null)) {
    $new['days'] = array_values(array_unique(array_filter(array_map('intval', $b->days), fn($d) => $d >= 0 && $d <= 6)));
    if (!$new['days']) fail(400, 'Kam se kam ek din chuniye.');
  }
  if (isset($b->time)) { if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$b->time)) fail(400, 'Time 18:30 jaisa likhiye.'); $new['time'] = (string)$b->time; }
  if (isset($b->seconds)) $new['seconds'] = max(12, min(58, (int)$b->seconds));
  foreach (['facebookPageId', 'instagramId', 'googleLocation'] as $f) if (isset($b->$f)) $new[$f] = mb_substr(trim((string)$b->$f), 0, 200);
  if (isset($b->webhookUrl)) {
    $u = trim((string)$b->webhookUrl);
    if ($u !== '' && !preg_match('#^https://hooks\.zapier\.com/[A-Za-z0-9/_\-]+$#', $u)) fail(400, 'Zapier ka webhook link https://hooks.zapier.com/ se shuru hota hai.');
    $new['webhookUrl'] = $u;
  }
  social_settings_save($new);
  return social_settings_public();
}

// ---- jobs ------------------------------------------------------------------
function social_jobs(): array { return array_map(fn($r) => $r['value'], records_list(SOCIAL_KEY)); }
function social_job(string $id): ?object {
  $st = db()->prepare('SELECT v FROM auricity_records WHERE k = ? AND id = ?');
  $st->execute([SOCIAL_KEY, $id]);
  $v = $st->fetchColumn();
  $o = $v === false ? null : dec((string)$v);
  return is_object($o) ? $o : null;
}
function social_need(string $id): object { return social_job($id) ?? fail(404, 'Video nahi mila.'); }
function social_save(object $j, array $fields = []): object {
  foreach ($fields as $k => $v) $j->$k = $v;
  $j->updatedAt = now_iso();
  records_upsert(SOCIAL_KEY, [['id' => $j->id, 'value' => $j]]);
  return $j;
}
/** Change a job only if it still has one of these states (two callers can never both win). */
function social_move(string $id, array $from, array $fields): ?object {
  $pdo = db();
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT v FROM auricity_records WHERE k = ? AND id = ? FOR UPDATE');
  $st->execute([SOCIAL_KEY, $id]);
  $v = $st->fetchColumn();
  $j = $v === false ? null : dec((string)$v);
  if (!is_object($j) || !in_array($j->status, $from, true)) { $pdo->rollBack(); return null; }
  foreach ($fields as $k => $x) $j->$k = $x;
  $j->updatedAt = now_iso();
  $pdo->prepare('UPDATE auricity_records SET v = ? WHERE k = ? AND id = ?')->execute([enc($j), SOCIAL_KEY, $id]);
  $pdo->commit();
  return $j;
}

function social_listing(object $j): ?array {
  foreach ([['propertyId', 'auricity_properties', 'property'], ['projectId', 'auricity_projects', 'project']] as [$f, $key, $kind]) {
    if (empty($j->$f)) continue;
    foreach (records_list($key) as $r) if ($r['id'] === (string)$j->$f) return ['kind' => $kind, 'item' => $r['value']];
  }
  return null;
}
function social_site(): string {
  $cfg = rtrim((string)(config()['site_url'] ?? ''), '/');
  return $cfg !== '' ? $cfg : 'https://' . preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'auricity.com'));
}
/** True facts for the film and the text. Only what the listing really says. */
function social_facts(object $j): array {
  $l = social_listing($j);
  $set = doc_get('auricity_settings');
  $phone = trim((string)(get($set, 'supportPhone') ?? ''));
  $out = ['site' => preg_replace('#^https?://#', '', social_site()), 'link' => social_site(), 'phone' => $phone, 'lines' => []];
  if (!$l) return $out;
  $v = $l['item'];
  $area = (float)(get($v, 'carpetArea') ?: get($v, 'builtupArea') ?: 0);
  $bhk = (int)(get($v, 'bedrooms') ?: get($v, 'bhk') ?: 0);
  $price = (string)(get($v, 'priceDisplay') ?: get($v, 'priceRange') ?: '');
  $type = (string)(get($v, 'propertyType') ?: '');
  $place = (string)(get($v, 'locality') ?: '');
  $out['title'] = (string)(get($v, 'title') ?: get($v, 'name') ?: '');
  $out['description'] = mb_substr((string)get($v, 'description'), 0, 1500);
  $out['price'] = $price; $out['type'] = $type; $out['locality'] = $place; $out['bhk'] = $bhk ?: null; $out['area'] = $area ?: null;
  $out['link'] = social_site() . listing_path($v, $l['kind']);
  $out['phone'] = trim((string)(get($v, 'displayPhone') ?: '')) ?: $phone;
  $out['lines'] = array_values(array_filter([$price, trim(($bhk ? "$bhk BHK " : '') . $type), $area ? number_format($area) . ' sq.ft' : '', $place,
    get($v, 'zeroBrokerage') === false ? '' : '0% Brokerage'], 'strlen'));
  $out['photos'] = array_values(array_filter(array_map(fn($p) => is_string($p) ? $p : '', images_of($v)), fn($p) => strpos($p, '/uploads/') === 0 || strpos($p, 'https://') === 0));
  return $out;
}

/** "Gut No. 22, Suncity, Satara Parisar" -> #SataraParisar */
function social_place_tag(string $place): string {
  $parts = array_filter(array_map('trim', explode(',', $place)), fn($p) => $p !== '' && !preg_match('/\d/', $p));
  $t = preg_replace('/[^A-Za-z]/', '', ucwords((string)end($parts)));
  return $t !== '' && strlen($t) <= 24 ? "#$t" : '';
}

/** Fill hook, title and caption that are still empty: free AI if the site has a key, else a plain true text. */
function social_fill_text(object $j): object {
  $f = social_facts($j);
  $what = trim(($f['bhk'] ?? null ? $f['bhk'] . ' BHK ' : '') . ($f['type'] ?? '')) ?: 'property';
  $place = $f['locality'] ?? '';
  $t = [
    'hook' => ($f['price'] ?? '') !== '' ? "{$f['price']} mein $what kaisa milta hai?" : 'Ghar dekhne se pehle ye video dekh lo',
    'title' => ($f['title'] ?? '') !== '' ? $f['title'] : 'Auricity property tour',
    'caption' => implode("\n", array_filter([$f['title'] ?? '', implode(' • ', $f['lines']), "Poori detail aur photos: {$f['link']}", $f['phone'] !== '' ? "Site visit ke liye: {$f['phone']}" : ''], 'strlen')),
    'hashtags' => array_values(array_filter(['#ChhatrapatiSambhajinagar', '#RealEstate', '#PropertyTour', social_place_tag($place)], fn($h) => strlen($h) > 1)),
  ];
  $missing = array_filter(['hook', 'title', 'caption'], fn($k) => trim((string)($j->$k ?? '')) === '');
  if ($missing && ai_available()) {
    $facts = enc(array_diff_key($f, ['photos' => 1]) + ['note' => (string)($j->note ?? '')]);
    try {
      $r = parse_ai_json(ai_generate([['role' => 'user', 'parts' => [['text' => "Write the texts for a 30-40 second vertical property reel for buyers in Chhatrapati Sambhajinagar.\nFACTS (the only facts you may use; never invent a price, size, distance, offer or claim): $facts\n"
        . "Return JSON: \"hook\" = on-screen line for the first 3 seconds, max 8 words, simple Hinglish in Roman letters, names a real mistake, doubt or number that a buyer cares about, no shouting, no emoji; \"title\" = max 70 characters; \"caption\" = 2-4 short lines in Hinglish that end with a question for the comments, without links, phone numbers or hashtags; \"hashtags\" = 4 local hashtags."]]]],
        ['responseMimeType' => 'application/json', 'temperature' => 0.6]));
      foreach (['hook' => 90, 'title' => 95] as $k => $max) if (is_string($r->$k ?? null) && trim($r->$k) !== '') $t[$k] = mb_substr(trim($r->$k), 0, $max);
      if (is_string($r->caption ?? null) && trim($r->caption) !== '') $t['caption'] = trim($r->caption) . "\n\nPoori detail aur photos: {$f['link']}" . ($f['phone'] !== '' ? "\nSite visit: {$f['phone']}" : '');
      if (is_array($r->hashtags ?? null)) { $h = array_values(array_filter(array_map(fn($x) => is_string($x) ? '#' . preg_replace('/[^\p{L}\p{N}_]/u', '', $x) : '', $r->hashtags), fn($x) => mb_strlen($x) > 2)); if ($h) $t['hashtags'] = array_slice($h, 0, 6); }
    } catch (Throwable $e) { error_log('[auricity social] text: ' . $e->getMessage()); }
  }
  foreach ($missing as $k) $j->$k = $t[$k];
  if (!is_array($j->hashtags ?? null) || !$j->hashtags) $j->hashtags = $t['hashtags'];
  return $j;
}

function social_create(array $in): object {
  $j = (object)['id' => 'vid-' . now_ms() . '-' . bin2hex(random_bytes(3)), 'status' => 'collecting', 'clips' => [], 'results' => new stdClass(),
    'platforms' => social_settings()->platforms, 'createdAt' => now_iso(), 'hook' => '', 'title' => '', 'caption' => '', 'hashtags' => [], 'note' => '',
    'propertyId' => '', 'projectId' => '', 'useListingPhotos' => false];
  return social_save(social_apply($j, $in));
}
function social_apply(object $j, array $in): object {
  foreach (['hook' => 120, 'title' => 100, 'caption' => 2000, 'note' => 1000, 'propertyId' => 120, 'projectId' => 120] as $k => $max)
    if (isset($in[$k]) && is_scalar($in[$k])) $j->$k = mb_substr(trim((string)$in[$k]), 0, $max);
  if (isset($in['useListingPhotos'])) $j->useListingPhotos = (bool)$in['useListingPhotos'];
  if (is_array($in['platforms'] ?? null)) $j->platforms = array_values(array_intersect(SOCIAL_PLATFORMS, $in['platforms']));
  if (is_array($in['hashtags'] ?? null)) $j->hashtags = array_slice(array_values(array_filter(array_map(fn($h) => is_string($h) ? '#' . preg_replace('/[^\p{L}\p{N}_]/u', '', $h) : '', $in['hashtags']), fn($h) => mb_strlen($h) > 1)), 0, 10);
  if (isset($in['seconds'])) $j->seconds = max(12, min(58, (int)$in['seconds']));
  return $j;
}

/** Next free posting time (India time), at least 2 hours from now so that there is time to look at the film. */
function social_next_slot(string $exceptId = ''): string {
  $s = social_settings();
  $taken = [];
  foreach (social_jobs() as $j) if ($j->id !== $exceptId && !empty($j->postAt) && in_array($j->status, ['scheduled', 'posting', 'posted'], true)) $taken[$j->postAt] = true;
  $tz = new DateTimeZone('Asia/Kolkata');
  [$h, $m] = array_map('intval', explode(':', $s->time));
  for ($d = 0; $d < 400; $d++) {
    $t = (new DateTimeImmutable('now', $tz))->modify("+$d day")->setTime($h, $m);
    if (!in_array((int)$t->format('w'), $s->days, true) || $t->getTimestamp() < time() + 7200) continue;
    $iso = gmdate('Y-m-d\TH:i:s\Z', $t->getTimestamp());
    if (!isset($taken[$iso])) return $iso;
  }
  return gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
}

/** The buttons of the admin panel and of Claude. Returns the job or an error text. */
function social_action(string $id, string $action, ?string $postAt = null) {
  $j = social_job($id);
  if (!$j) return 'Video nahi mila.';
  if ($action === 'edit') {
    if (!$j->clips && !($j->useListingPhotos && !empty(social_facts($j)['photos']))) return 'Pehle clips ya photos upload karein (ya property ki photos use karein).';
    if (!in_array($j->status, ['collecting', 'failed', 'ready', 'scheduled', 'queued'], true)) return 'Ye video abhi edit ya post ho raha hai, ya post ho chuka hai.';
    $t = social_fill_text($j);
    return social_move($id, [$j->status], ['status' => 'queued', 'error' => null, 'attempts' => 0, 'postAt' => null, 'hook' => $t->hook, 'title' => $t->title, 'caption' => $t->caption, 'hashtags' => $t->hashtags]) ?? 'Dobara try karein.';
  }
  if ($action === 'schedule' || $action === 'post_now') {
    if (empty($j->videoUrl)) return 'Video abhi bana nahi hai.';
    if (!$j->platforms) return 'Kam se kam ek platform chuniye.';
    $at = $action === 'post_now' ? gmdate('Y-m-d\TH:i:s\Z') : social_next_slot($id);
    if ($action === 'schedule' && $postAt) { $ts = strtotime($postAt); if (!$ts) return 'Time samajh nahi aaya.'; $at = gmdate('Y-m-d\TH:i:s\Z', $ts); }
    if ($action === 'post_now' && social_settings()->webhookUrl === '') return 'Platforms abhi connect nahi hain: Settings mein Zapier ka link daalna baaki hai.';
    $r = social_move($id, ['ready', 'scheduled', 'post_failed'], ['status' => 'scheduled', 'postAt' => $at, 'error' => null]);
    if (!$r) return 'Ye video abhi post nahi ho sakta (status: ' . $j->status . ').';
    if ($action === 'post_now') { social_post($id); return social_job($id); }
    return $r;
  }
  if ($action === 'hold') return social_move($id, ['scheduled', 'queued'], ['status' => empty($j->videoUrl) ? 'collecting' : 'ready', 'postAt' => null]) ?? 'Ye video ab roka nahi ja sakta.';
  return 'Unknown action';
}

// ---- posting ----------------------------------------------------------------
function social_post(string $id): void {
  $s = social_settings();
  if ($s->webhookUrl === '') return;                       // not connected yet: stays scheduled
  $token = bin2hex(random_bytes(24));
  $j = social_move($id, ['scheduled'], ['status' => 'posting', 'postingAt' => now_ms(), 'callbackHash' => hash('sha256', $token)]);
  if (!$j) return;
  // A retry only goes where it has not been posted yet.
  $todo = array_values(array_filter($j->platforms, fn($p) => empty($j->results->$p->ok)));
  $site = social_site(); $f = social_facts($j);
  $tags = implode(' ', $j->hashtags ?? []);
  $music = trim((string)($j->musicCredit ?? ''));
  $caption = trim($j->caption . "\n\n" . $tags . ($music !== '' ? "\n\n$music" : ''));
  $payload = ['job_id' => $j->id, 'platforms' => implode(',', $todo), 'video_url' => $site . $j->videoUrl, 'google_video_url' => $site . ($j->googleVideoUrl ?: $j->videoUrl),
    'title' => $j->title, 'caption' => $caption, 'summary' => mb_substr($j->caption, 0, 1400), 'link' => $f['link'],
    'facebook_page_id' => $s->facebookPageId, 'instagram_id' => $s->instagramId, 'google_location' => $s->googleLocation,
    'callback_url' => $site . '/api/social/callback', 'callback_token' => $token];
  try { [$code] = social_http_post($s->webhookUrl, $payload); } catch (Throwable $e) { $code = 0; }
  if ($code < 200 || $code >= 300) social_move($id, ['posting'], ['status' => 'post_failed', 'error' => "Zapier ne jawab nahi diya (HTTP $code). Dobara try karein."]);
}
function social_http_post(string $url, array $data): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => enc($data)]);
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);
  return [$code, (string)$body];
}
/** Runs whenever the editor asks for work (every few minutes): due posts, stuck jobs. */
function social_tick(): void {
  foreach (social_jobs() as $j) {
    if ($j->status === 'scheduled' && strtotime((string)$j->postAt) <= time()) {
      // Not connected yet: move on to the next free day, so that they never all go out at once later.
      if (social_settings()->webhookUrl === '') social_move($j->id, ['scheduled'], ['postAt' => social_next_slot($j->id)]);
      else social_post($j->id);
    }
    if ($j->status === 'posting' && (int)($j->postingAt ?? 0) < now_ms() - 45 * 60000)
      social_move($j->id, ['posting'], ['status' => 'post_failed', 'error' => 'Zapier se jawab nahi aaya. Pehle page par dekh lein ki video post hua ya nahi, phir dobara post karein.']);
    if ($j->status === 'editing' && (int)($j->editingAt ?? 0) < now_ms() - 90 * 60000)
      social_move($j->id, ['editing'], (int)($j->attempts ?? 0) >= 3 ? ['status' => 'failed', 'error' => 'Editing 3 baar beech mein ruk gayi.'] : ['status' => 'queued']);
  }
}
function route_social_callback(): void {
  $b = body();
  $j = social_need((string)($b->job_id ?? ''));
  if (empty($j->callbackHash) || !hash_equals($j->callbackHash, hash('sha256', (string)($b->token ?? '')))) fail(403, 'Not allowed');
  $res = $b->results ?? null;
  if (is_string($res)) $res = dec($res);
  if (!is_object($res)) fail(400, 'results missing');
  $all = is_object($j->results ?? null) ? clone $j->results : new stdClass();
  foreach (SOCIAL_PLATFORMS as $p) if (is_object($res->$p ?? null)) {
    $url = (string)($res->$p->url ?? '');
    $all->$p = (object)['ok' => ($res->$p->ok ?? false) === true, 'url' => preg_match('#^https://#', $url) ? mb_substr($url, 0, 400) : '', 'error' => mb_substr((string)($res->$p->error ?? ''), 0, 300), 'at' => now_iso()];
  }
  $bad = array_values(array_filter($j->platforms, fn($p) => empty($all->$p->ok)));
  social_save($j, ['results' => $all, 'callbackHash' => null, 'status' => $bad ? 'post_failed' : 'posted', 'postedAt' => now_iso(),
    'error' => $bad ? 'Nahi hua: ' . implode(', ', $bad) : null]);
  respond(200, ['ok' => true]);
}

// ---- files --------------------------------------------------------------------
/** One file in pieces (phones lose the connection on big videos). Returns the final /uploads/ path, or null while more pieces follow. */
function social_take_chunk(string $ext): ?string {
  $u = (string)($_GET['upload'] ?? ''); $i = (int)($_GET['i'] ?? -1); $n = (int)($_GET['n'] ?? 0);
  $max = max(60, (int)(config()['max_clip_mb'] ?? 700)) * 1048576;
  if (!preg_match('/^[a-f0-9]{24}$/', $u) || $i < 0 || $n < 1 || $i >= $n || $n > 400) fail(400, 'Upload adhura hai, dobara try karein.');
  $dir = upload_dir();
  $part = "$dir/part-$u.tmp";
  $have = is_file($part) ? filesize($part) : 0;
  $at = (int)($_GET['at'] ?? -1);
  if ($at !== $have && !($at === 0 && $i === 0)) respond(409, ['error' => 'Piece out of order', 'have' => $have]);
  $in = fopen('php://input', 'rb');
  $out = fopen($part, $i === 0 ? 'wb' : 'ab');
  $size = stream_copy_to_stream($in, $out, SOCIAL_CHUNK_MAX + 1);
  fclose($in); fclose($out);
  clearstatcache();
  $total = (int)filesize($part);
  if (!$size || $size > SOCIAL_CHUNK_MAX || $total > $max) { @unlink($part); fail(413, 'File khaali ya bahut badi hai (max ' . intdiv($max, 1048576) . ' MB).'); }
  if ($i < $n - 1) return null;
  $head = (string)file_get_contents($part, false, null, 0, 16);
  $ok = in_array($ext, ['mp4', 'mov', 'm4v'], true) ? substr($head, 4, 4) === 'ftyp' || in_array(substr($head, 4, 4), ['moov', 'wide', 'mdat', 'free'], true)
    : ($ext === 'webm' ? substr($head, 0, 4) === "\x1A\x45\xDF\xA3" : (bool)@getimagesize($part));
  if (!$ok) { @unlink($part); fail(400, 'Ye file video ya photo nahi lagti.'); }
  $name = now_ms() . '-' . bin2hex(random_bytes(10)) . '.' . $ext;
  rename($part, "$dir/$name");
  return "/uploads/$name";
}
function social_forget_file(?string $url): void {
  if (is_string($url) && preg_match('#^/uploads/([A-Za-z0-9._-]+)$#', $url, $m)) @unlink(upload_dir() . '/' . $m[1]);
}
function route_social_clip(string $jobId): void {
  $j = social_need($jobId);
  if (in_array($j->status, ['editing', 'posting', 'posted'], true)) fail(409, 'Is video mein ab clip nahi jud sakti.');
  if (count($j->clips) >= 40) fail(400, 'Ek video mein 40 clips tak.');
  $ext = strtolower(pathinfo((string)($_GET['name'] ?? ''), PATHINFO_EXTENSION));
  if (!isset(SOCIAL_TYPES[$ext])) fail(400, 'MP4/MOV video ya JPG/PNG photo bhejiye.');
  $url = social_take_chunk($ext);
  if ($url === null) respond(200, ['ok' => true, 'more' => true]);
  $pdo = db(); $pdo->beginTransaction();                    // two clips may finish at the same moment
  $st = $pdo->prepare('SELECT v FROM auricity_records WHERE k = ? AND id = ? FOR UPDATE'); $st->execute([SOCIAL_KEY, $jobId]);
  $j = dec((string)$st->fetchColumn());
  $j->clips[] = (object)['url' => $url, 'kind' => SOCIAL_TYPES[$ext], 'name' => mb_substr((string)($_GET['name'] ?? ''), 0, 120), 'size' => filesize(upload_dir() . '/' . basename($url))];
  $pdo->prepare('UPDATE auricity_records SET v = ? WHERE k = ? AND id = ?')->execute([enc($j), SOCIAL_KEY, $jobId]);
  $pdo->commit();
  respond(201, ['ok' => true, 'url' => $url, 'count' => count($j->clips)]);
}

// ---- editor (worker) --------------------------------------------------------------
function social_require_worker(): void {
  $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
  $k = stripos($h, 'Bearer ') === 0 ? trim(substr($h, 7)) : '';
  $s = social_settings();
  if ($s->workerKeyHash === '' || $k === '' || !hash_equals($s->workerKeyHash, hash('sha256', $k))) {
    if (!rate_hit('social-worker-fail', 30, 15 * 60000)) fail(429, 'Too many wrong keys');
    fail(401, 'Wrong worker key');
  }
}
function route_social_worker(string $method, array $seg): void {
  social_require_worker();
  $what = $seg[2] ?? '';
  if ($what === 'next' && $method === 'POST') {
    social_settings_save(['workerSeenAt' => now_ms()]);
    social_tick();
    $wait = array_values(array_filter(array_reverse(social_jobs()), fn($j) => $j->status === 'queued'));
    if (($_GET['peek'] ?? '') === '1') respond(200, ['waiting' => count($wait)]);
    foreach ($wait as $w) {
      $j = social_move($w->id, ['queued'], ['status' => 'editing', 'editingAt' => now_ms(), 'attempts' => (int)($w->attempts ?? 0) + 1]);
      if (!$j) continue;
      $f = social_facts($j);
      $abs = fn($u) => strpos($u, '/') === 0 ? social_site() . $u : $u;
      $clips = array_map(fn($c) => ['url' => $abs($c->url), 'kind' => $c->kind], $j->clips);
      if ($j->useListingPhotos) foreach (array_slice($f['photos'] ?? [], 0, 20) as $p) $clips[] = ['url' => $abs($p), 'kind' => 'photo'];
      respond(200, ['job' => ['id' => $j->id, 'hook' => $j->hook, 'title' => $j->title, 'lines' => $f['lines'], 'phone' => $f['phone'], 'site' => $f['site'],
        'seconds' => (int)($j->seconds ?? social_settings()->seconds), 'clips' => $clips]]);
    }
    respond(200, ['job' => null]);
  }
  $j = social_need((string)($_GET['job'] ?? ''));
  if ($j->status !== 'editing') fail(409, 'Ye job ab editing mein nahi hai.');
  if ($what === 'file' && $method === 'POST') {
    $field = ['video' => ['videoUrl', 'mp4'], 'google' => ['googleVideoUrl', 'mp4'], 'cover' => ['coverUrl', 'jpg']][$_GET['kind'] ?? ''] ?? null;
    if (!$field) fail(400, 'kind missing');
    $url = social_take_chunk($field[1]);
    if ($url === null) respond(200, ['ok' => true, 'more' => true]);
    $old = $j->{$field[0]} ?? null;
    social_save($j, [$field[0] => $url]);
    social_forget_file($old);
    respond(201, ['url' => $url]);
  }
  if ($what === 'done' && $method === 'POST') {
    if (empty($j->videoUrl)) fail(400, 'No film was sent');
    $b = body(); $auto = social_settings()->autoPost;
    social_save($j, ['status' => $auto ? 'scheduled' : 'ready', 'postAt' => $auto ? social_next_slot($j->id) : null, 'duration' => (float)($b->duration ?? 0), 'mode' => mb_substr((string)($b->mode ?? ''), 0, 20),
      'musicCredit' => mb_substr((string)($b->music_credit ?? ''), 0, 200), 'editedAt' => now_iso(), 'error' => null]);
    respond(200, ['ok' => true]);
  }
  if ($what === 'fail' && $method === 'POST') {
    social_save($j, ['status' => 'failed', 'error' => mb_substr((string)(body()->error ?? 'Editing nahi ho payi.'), 0, 300)]);
    respond(200, ['ok' => true]);
  }
  fail(404, 'Not found');
}

// ---- routes --------------------------------------------------------------------------
function route_social(string $method, array $seg): void {
  $what = $seg[1] ?? '';
  if ($what === 'worker') route_social_worker($method, $seg);
  if ($what === 'callback' && $method === 'POST') route_social_callback();
  require_admin();
  if ($what === 'videos' && count($seg) === 2) {
    if ($method === 'GET') respond(200, ['videos' => array_map('social_view', social_jobs()), 'settings' => social_settings_public()]);
    if ($method === 'POST') respond(201, ['video' => social_view(social_create(get_object_vars(body())))]);
  }
  if ($what === 'videos' && isset($seg[2])) {
    $id = $seg[2]; $j = social_need($id);
    if (count($seg) === 4 && $seg[3] === 'clips' && $method === 'POST') route_social_clip($id);
    if (count($seg) === 4 && $seg[3] === 'link' && $method === 'POST') respond(200, ['link' => social_upload_link($id)]);
    if (count($seg) === 4 && $seg[3] === 'action' && $method === 'POST') {
      $b = body(); $r = social_action($id, (string)($b->action ?? ''), isset($b->postAt) ? (string)$b->postAt : null);
      is_string($r) ? fail(400, $r) : respond(200, ['video' => social_view($r)]);
    }
    if (count($seg) === 3 && $method === 'PATCH') {
      if (in_array($j->status, ['posting', 'posted'], true)) fail(409, 'Post ho chuka video yahan se nahi badalta.');
      respond(200, ['video' => social_view(social_save(social_apply($j, get_object_vars(body()))))]);
    }
    if (count($seg) === 3 && $method === 'DELETE') {
      if (in_array($j->status, ['editing', 'posting'], true)) fail(409, 'Abhi kaam chal raha hai, thodi der baad delete karein.');
      social_delete($j); respond(200, ['ok' => true]);
    }
  }
  if ($what === 'settings' && $method === 'POST') respond(200, ['settings' => social_settings_update(body())]);
  if ($what === 'worker-key' && $method === 'POST') {
    $k = bin2hex(random_bytes(32));
    social_settings_save(['workerKeyHash' => hash('sha256', $k)]);
    respond(200, ['key' => $k]);                               // shown once, only its hash is kept
  }
  fail(404, 'Not found');
}
function social_view(object $j): object { $o = clone $j; unset($o->callbackHash); return $o; }
function social_delete(object $j): void {
  foreach ($j->clips as $c) social_forget_file($c->url ?? null);
  foreach (['videoUrl', 'googleVideoUrl', 'coverUrl'] as $f) social_forget_file($j->$f ?? null);
  records_delete(SOCIAL_KEY, [$j->id]);
}

// ---- phone page -------------------------------------------------------------------------
function social_upload_link(string $id): string { return social_site() . '/api/video-upload?t=' . rawurlencode(sign_token('video_upload', $id, 72)); }
function route_social_upload(string $method): void {
  $v = verify_token((string)($_GET['t'] ?? ''));
  $j = $v && $v['role'] === 'video_upload' ? social_job($v['sub']) : null;
  if (!$j) {
    if ($method === 'POST') fail(403, 'Ye link purana ho gaya hai.');
    http_response_code(403); header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:sans-serif;padding:24px"><h2>Link purana ho gaya</h2><p>Admin panel ya Claude se naya link lijiye.</p></body>'; exit;
  }
  if ($method === 'POST') {
    if (($_GET['done'] ?? '') === '1') { $r = social_action($j->id, 'edit'); is_string($r) ? fail(400, $r) : respond(200, ['ok' => true]); }
    route_social_clip($j->id);
  }
  if ($method !== 'GET') fail(405, 'Not allowed');
  header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
  header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'");
  $f = social_facts($j);
  echo str_replace(['{{NAME}}', '{{COUNT}}'], [htmlspecialchars(($f['title'] ?? '') ?: ($j->title ?: 'Naya video'), ENT_QUOTES), (string)count($j->clips)], SOCIAL_UPLOAD_PAGE);
  exit;
}
const SOCIAL_UPLOAD_PAGE = <<<'HTML'
<!doctype html><html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Auricity: clips bhejiye</title>
<style>body{font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#F7F8FA;color:#0F172A;margin:0;padding:20px}.card{max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:22px}
h1{font-size:21px;margin:0 0 6px;color:#102B59}p{font-size:15px;line-height:1.5;color:#475569}.b{display:block;width:100%;box-sizing:border-box;text-align:center;border:0;background:#F2621E;color:#fff;font:700 16px system-ui;padding:16px;border-radius:14px;margin:14px 0}
.b.two{background:#1E4FA8}.b:disabled{opacity:.45}input{display:none}#bar{height:10px;border-radius:9px;background:#e2e8f0;overflow:hidden}#bar i{display:block;height:100%;width:0;background:#1E4FA8}.err{color:#b91c1c}</style></head><body><div class="card">
<h1>{{NAME}}</h1><p>Kachchi clips chuniye: bahar ka view, hall, kitchen, bedroom, balcony. Phone seedha (khada) pakadkar, har jagah 5-8 second. Editing apne aap hogi.</p>
<label class="b">Clips ya photos chuniye<input id="f" type="file" accept="video/*,image/*" multiple></label><div id="bar"><i></i></div><p id="s">Abhi tak {{COUNT}} clips aa chuki hain.</p>
<button class="b two" id="d" type="button">Ho gaya, video bana do</button></div><script>
const $=i=>document.getElementById(i),f=$('f'),s=$('s'),d=$('d'),bar=document.querySelector('#bar i'),C=6*1024*1024;
const say=(t,e)=>{s.textContent=t;s.className=e?'err':''};
async function send(file){const u=[...crypto.getRandomValues(new Uint8Array(12))].map(b=>b.toString(16).padStart(2,'0')).join(''),n=Math.ceil(file.size/C)||1;
 for(let i=0;i<n;i++){const at=i*C;let ok=false;for(let k=0;k<6&&!ok;k++){try{const r=await fetch(location.href+'&name='+encodeURIComponent(file.name)+'&upload='+u+'&i='+i+'&n='+n+'&at='+at,{method:'POST',headers:{'Content-Type':'application/octet-stream'},body:file.slice(at,at+C)});
  const j=await r.json().catch(()=>({}));if(r.ok||(r.status===409&&j.have>at)){ok=true}else if(r.status>=400&&r.status<500)throw{stop:j.error||'nahi hua'}}catch(e){if(e.stop)throw new Error(e.stop)}if(!ok)await new Promise(r=>setTimeout(r,1500*(k+1)))}
  if(!ok)throw new Error('internet ruk gaya');bar.style.width=Math.round((i+1)/n*100)+'%'}}
f.onchange=async()=>{const files=[...f.files];let ok=0,bad=[];d.disabled=true;for(const x of files){say('Upload: '+(ok+bad.length+1)+' / '+files.length+' ('+x.name+')');bar.style.width='0';try{await send(x);ok++}catch(e){bad.push(x.name+': '+e.message)}}
 say(ok+' clips aa gayi.'+(bad.length?' Nahi aayi: '+bad.join(', '):' Aur ho to chuniye, warna neeche ka button dabaiye.'),bad.length);d.disabled=false;f.value=''};
d.onclick=async()=>{d.disabled=true;const r=await fetch(location.href+'&done=1',{method:'POST'}).catch(()=>null);const j=r?await r.json().catch(()=>({})):{};if(r&&r.ok)say('Ho gaya! Video ban raha hai. Ye page band kar sakte hain.');else{say(j.error||'Dobara try karein.',1);d.disabled=false}};
</script></body></html>
HTML;
