<?php
// AI endpoints used by the site: valuation, listing enhancer and the admin AI
// website assistant. Two FREE providers are supported, tried in this order:
//   1. Google Gemini (free key from https://aistudio.google.com/apikey)
//   2. Groq (free key from https://console.groq.com/keys) — used if Gemini is
//      missing, over its free limit, or down.
// Without any key the endpoints fall back gracefully to built-in behaviour.
declare(strict_types=1);

// gemini-2.5-flash was retired by Google on 1 Dec 2026, so newer models are
// tried in order. 'gemini_model' in api/config.php can name a model to try first.
const GEMINI_MODELS = ['gemini-flash-latest', 'gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-2.5-flash'];
const GROQ_TEXT_MODEL = 'llama-3.3-70b-versatile';
const GROQ_VISION_MODEL = 'meta-llama/llama-4-scout-17b-16e-instruct';

function gemini_key(): string { return trim((string)(config()['gemini_api_key'] ?? '')); }
function groq_key(): string { return trim((string)(config()['groq_api_key'] ?? '')); }
function ai_available(): bool { return gemini_key() !== '' || groq_key() !== ''; }
function gemini_models(): array {
  $first = trim((string)(config()['gemini_model'] ?? ''));
  return array_values(array_unique(array_filter(array_merge([$first], GEMINI_MODELS))));
}
function ai_provider_names(): array {
  return array_values(array_filter([gemini_key() !== '' ? 'Gemini' : null, groq_key() !== '' ? 'Groq' : null]));
}

class AiHttpError extends RuntimeException {}

function http_post_json(string $url, array $headers, array $payload, int $timeout = 90): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => $timeout,
    CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($raw === false || $code >= 400) {
    $msg = $err ?: "HTTP $code";
    $body = json_decode((string)$raw, true);
    $apiMsg = is_array($body) ? (string)($body['error']['message'] ?? '') : '';
    if ($apiMsg !== '') $msg .= ': ' . mb_substr($apiMsg, 0, 240);
    throw new AiHttpError($msg, $code);
  }
  $data = json_decode((string)$raw, true);
  if (!is_array($data)) throw new RuntimeException('AI returned an unreadable response');
  return $data;
}

/** Calls Gemini and returns the response text (throws on failure). */
function gemini(array $contents, array $generationConfig = [], ?string $system = null): string {
  $payload = ['contents' => $contents];
  if ($generationConfig) $payload['generationConfig'] = $generationConfig;
  if ($system) $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
  // Works with both old "AIza..." and new "AQ...." AI Studio keys: the key goes
  // only in the x-goog-api-key header on the native endpoint.
  $last = null;
  foreach (gemini_models() as $model) {
    try {
      $data = http_post_json(
        'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
        ['x-goog-api-key: ' . gemini_key()], $payload);
    } catch (AiHttpError $e) {
      $last = $e;
      // Model missing/retired: try the next one. Any other error (bad key, quota) stops here.
      if (in_array($e->getCode(), [404], true) || stripos($e->getMessage(), 'not found') !== false || stripos($e->getMessage(), 'no longer available') !== false) continue;
      throw $e;
    }
    $text = '';
    foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
      if (!empty($part['thought'])) continue;
      $text .= (string)($part['text'] ?? '');
    }
    $GLOBALS['ai_last_model'] = $model;
    return $text;
  }
  throw $last ?? new RuntimeException('No Gemini model available');
}

/** Small live check used by /api/health?ai=1. Never returns the key. */
function ai_live_check(): array {
  if (!ai_available()) return ['ok' => false, 'error' => 'No AI key configured'];
  if (!rate_hit('ai-check', 20, 3600000)) return ['ok' => false, 'error' => 'Too many checks, try later'];
  try {
    $t = ai_generate([['role' => 'user', 'parts' => [['text' => 'Reply with the single word: OK']]]], ['temperature' => 0]);
    return ['ok' => trim($t) !== '', 'model' => $GLOBALS['ai_last_model'] ?? 'groq', 'sample' => mb_substr(trim($t), 0, 20)];
  } catch (Throwable $e) {
    $msg = $e->getMessage();
    foreach ([gemini_key(), groq_key()] as $k) if ($k !== '') $msg = str_replace($k, '***', $msg);
    return ['ok' => false, 'error' => mb_substr($msg, 0, 400)];
  }
}

/** Calls Groq (OpenAI-compatible) with Gemini-style contents. */
function groq(array $contents, array $generationConfig = [], ?string $system = null): string {
  $messages = [];
  if ($system) $messages[] = ['role' => 'system', 'content' => $system];
  $hasImage = false;
  foreach ($contents as $c) {
    $blocks = [];
    foreach ($c['parts'] ?? [] as $part) {
      if (isset($part['text'])) $blocks[] = ['type' => 'text', 'text' => (string)$part['text']];
      elseif (isset($part['inlineData'])) {
        $hasImage = true;
        $blocks[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $part['inlineData']['mimeType'] . ';base64,' . $part['inlineData']['data']]];
      }
    }
    $role = ($c['role'] ?? 'user') === 'model' ? 'assistant' : 'user';
    $messages[] = ['role' => $role, 'content' => $hasImage ? $blocks : implode("\n", array_map(fn($b) => $b['text'] ?? '', $blocks))];
  }
  if ($generationConfig && ($generationConfig['responseMimeType'] ?? '') === 'application/json' && $messages) {
    // Groq JSON mode needs the word "json" in the conversation.
    $messages[0]['content'] = is_array($messages[0]['content']) ? $messages[0]['content'] : ($messages[0]['content'] . "\nReply with JSON only.");
  }
  $payload = [
    'model' => $hasImage ? GROQ_VISION_MODEL : GROQ_TEXT_MODEL,
    'messages' => $messages,
    'temperature' => (float)($generationConfig['temperature'] ?? 0.4),
  ];
  if (!$hasImage && ($generationConfig['responseMimeType'] ?? '') === 'application/json') $payload['response_format'] = ['type' => 'json_object'];
  $data = http_post_json('https://api.groq.com/openai/v1/chat/completions', ['Authorization: Bearer ' . groq_key()], $payload);
  return (string)($data['choices'][0]['message']['content'] ?? '');
}

/** Tries every configured free provider in order; throws only if all fail. */
function ai_generate(array $contents, array $generationConfig = [], ?string $system = null): string {
  $errors = [];
  if (gemini_key() !== '') {
    try { $t = gemini($contents, $generationConfig, $system); if (trim($t) !== '') return $t; $errors[] = 'Gemini: empty'; }
    catch (Throwable $e) { $errors[] = 'Gemini: ' . $e->getMessage(); }
  }
  if (groq_key() !== '') {
    try { $t = groq($contents, $generationConfig, $system); if (trim($t) !== '') return $t; $errors[] = 'Groq: empty'; }
    catch (Throwable $e) { $errors[] = 'Groq: ' . $e->getMessage(); }
  }
  throw new RuntimeException($errors ? implode(' | ', $errors) : 'No AI key configured');
}

/** Gemini sometimes wraps JSON in markdown or prose; extract the first JSON object. */
function parse_ai_json(string $raw): object {
  $text = trim($raw);
  if ($text === '') throw new RuntimeException('AI returned an empty response');
  foreach ([$text, trim(preg_replace(['/^```(?:json)?\s*/i', '/\s*```$/'], '', $text))] as $c) {
    $d = json_decode($c);
    if (is_object($d)) return $d;
  }
  $start = strpos($text, '{');
  if ($start !== false) {
    $depth = 0; $inStr = false; $esc = false;
    for ($i = $start, $n = strlen($text); $i < $n; $i++) {
      $ch = $text[$i];
      if ($inStr) { if ($esc) $esc = false; elseif ($ch === '\\') $esc = true; elseif ($ch === '"') $inStr = false; continue; }
      if ($ch === '"') { $inStr = true; continue; }
      if ($ch === '{') $depth++;
      elseif ($ch === '}' && --$depth === 0) {
        $d = json_decode(substr($text, $start, $i - $start + 1));
        if (is_object($d)) return $d;
        break;
      }
    }
  }
  throw new RuntimeException('AI returned invalid JSON');
}

function ai_guard(bool $adminOnly = false): void {
  $p = principal();
  if ($adminOnly && !$p['admin']) fail(403, 'Admin login required');
  if (!$p['admin'] && !rate_hit('ai', 40, 3600000)) fail(429, 'Too many AI requests. Please try again later.');
}

function inr($n): string {
  // Indian digit grouping, e.g. 12,34,567
  $s = (string)(int)round((float)$n);
  if (strlen($s) <= 3) return $s;
  $last3 = substr($s, -3);
  $rest = substr($s, 0, -3);
  return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3;
}

function route_ai_valuation(): void {
  ai_guard();
  $b = body();
  $locality = (string)($b->locality ?? '');
  $propertyType = (string)($b->propertyType ?? '');
  $carpetArea = (float)($b->carpetArea ?? 0) ?: 1000;
  $bedrooms = $b->bedrooms ?? 2;
  $ageYears = (float)($b->ageYears ?? 0);
  $furnishing = (string)($b->furnishing ?? 'Unfurnished');
  $amenities = is_array($b->amenities ?? null) ? $b->amenities : [];
  $language = (string)($b->language ?? 'english');

  $rates = [
    'CIDCO N-1 to N-4' => 6200, 'CIDCO N-5 to N-8' => 5400, 'CIDCO N-9 to N-12' => 4800,
    'Jalna Road (Golden Mile)' => 8500, 'Beed Bypass Road' => 5800, 'Garkheda Parisar' => 4900,
    'Shendra MIDC / AURIC Smart City' => 4200, 'Waluj MIDC Industrial Area' => 3600, 'Chikalthana Industrial Area' => 4100,
    'Seven Hills / Cannought Place' => 7200, 'Osmanpura / Station Road' => 6500, 'Samarth Nagar & Nirala Bazar' => 7600,
    'Satara Parisar / Beed Highway' => 4300, 'Harsul / Jalgaon Road' => 3900, 'Paithan Road / IT Park' => 3500,
  ];
  $base = $rates[$locality] ?? 4800;
  $m = 1.0;
  if (strpos($propertyType, 'Villa') !== false) $m += 0.25;
  if (strpos($propertyType, 'Penthouse') !== false) $m += 0.35;
  if (strpos($propertyType, 'Commercial') !== false) $m += 0.40;
  if ($furnishing === 'Fully Furnished') $m += 0.12;
  if ($furnishing === 'Semi-Furnished') $m += 0.05;
  if (count($amenities) > 5) $m += 0.08;
  if ($ageYears > 10) $m -= 0.15; elseif ($ageYears > 5) $m -= 0.08;

  $rate = (int)round($base * $m);
  $fair = (int)round($rate * $carpetArea);
  $min = (int)round($fair * 0.94);
  $max = (int)round($fair * 1.07);
  $sdMale = (int)round($fair * 0.06);
  $sdFemale = (int)round($fair * 0.05);
  $reg = min(30000, (int)round($fair * 0.01));
  $rent = (int)round(($fair * 0.032) / 12);

  $analysis = "Based on recent sales velocity in $locality, this $propertyType of $carpetArea sq.ft holds strong capital appreciation prospects driven by proximity to major transit corridors and commercial expansion.";
  if (ai_available()) {
    try {
      $lakhs = number_format($fair / 100000, 1, '.', '');
      $prompt = "Provide a concise 3-bullet expert real estate valuation analysis in $language for a $propertyType located in $locality, Chhatrapati Sambhajinagar with $carpetArea sq.ft carpet area, $bedrooms bedrooms, and estimated price of ₹$lakhs Lakhs. Include rental demand, appreciation outlook for next 3 years, and key locality drivers.";
      $t = ai_generate([['role' => 'user', 'parts' => [['text' => $prompt]]]], ['temperature' => 0.5],
        'You are a certified Marathwada real estate appraiser and market analyst. Keep the output to 3 sharp, bulleted insights.');
      if (trim($t) !== '') $analysis = $t;
    } catch (Throwable $e) { /* keep fallback text */ }
  }

  respond(200, [
    'fairPrice' => $fair, 'minPrice' => $min, 'maxPrice' => $max, 'ratePerSqFt' => $rate, 'confidenceScore' => 94,
    'rentalYieldPercent' => 3.2, 'estimatedMonthlyRent' => $rent,
    'stampDutyMale' => $sdMale, 'stampDutyFemale' => $sdFemale, 'registrationFee' => $reg,
    'totalRegistrationMale' => $sdMale + $reg, 'totalRegistrationFemale' => $sdFemale + $reg,
    'trend' => 'Rising (+7.8% YoY)', 'aiAnalysis' => $analysis,
    'estimatedPriceMin' => $min, 'estimatedPriceMax' => $max, 'recommendedPrice' => $fair,
    'estimatedRentMonthly' => $rent, 'pricePerSqFt' => $rate, 'growthProjection' => 'Rising (+7.8% YoY)',
    'valuationSummary' => $analysis,
    'keyHighlights' => [
      'Estimated rate: ₹' . inr($rate) . '/sq.ft',
      'Expected monthly rent: ₹' . inr($rent),
      'Use this as an estimate; verify with recent local transactions before making a final decision.',
    ],
    'language' => $language,
  ]);
}

function route_ai_enhance_listing(): void {
  ai_guard();
  $b = body();
  $bhk = $b->bhk ?? 2; $locality = (string)($b->locality ?? ''); $type = (string)($b->propertyType ?? '');
  $area = $b->areaSqFt ?? ''; $furnishing = (string)($b->furnishing ?? '');
  $amen = is_array($b->amenities ?? null) ? implode(', ', array_map('strval', $b->amenities)) : '';
  $lang = (string)($b->language ?? 'english');
  $fallback = [
    'enhancedTitle' => "Premium $bhk BHK $type in $locality | Vastu Compliant",
    'enhancedDescription' => "Exceptional opportunity to acquire a well-maintained $bhk BHK $type situated in the heart of $locality, Chhatrapati Sambhajinagar. Boasting $area sq.ft carpet area, clear freehold title, and excellent proximity to schools, hospitals, and transit hubs.",
    'recommendedKeywords' => ['24/7 Corporation Water', 'Lift with DG Backup', 'MahaRERA Approved'],
  ];
  if (!ai_available()) respond(200, $fallback);
  $title = (string)($b->rawTitle ?? '');
  $prompt = "Write an optimized luxury real estate listing title, high-converting description, and 4 high-demand amenity tags for a property in Chhatrapati Sambhajinagar:\n- Title draft: $title\n- Locality: $locality\n- Property type: $type\n- BHK: $bhk\n- Area: $area sq.ft\n- Furnishing: $furnishing\n- Amenities: $amen\nLanguage: $lang\n\nOutput JSON with keys:\n\"enhancedTitle\": string (punchy, high click-through rate, under 80 chars)\n\"enhancedDescription\": string (2 paragraphs highlighting location advantages in Sambhajinagar, water security, and legal clarity)\n\"recommendedKeywords\": string[] (3-4 localized keywords)";
  try {
    respond(200, parse_ai_json(ai_generate([['role' => 'user', 'parts' => [['text' => $prompt]]]], ['responseMimeType' => 'application/json', 'temperature' => 0.7])));
  } catch (Throwable $e) {
    respond(200, ['enhancedTitle' => "Prime $bhk BHK in $locality | Clear Title", 'enhancedDescription' => "Well ventilated property in $locality with 24/7 water and dedicated car parking."]);
  }
}

function route_ai_home_editor(): void {
  ai_guard(true);
  $b = body();
  $instruction = (string)($b->instruction ?? '');
  $image = $b->image ?? null;
  if (trim($instruction) === '' && !$image) fail(400, 'Instruction or image is required');
  $config = $b->config ?? new stdClass();
  if (!ai_available()) {
    respond(200, ['configured' => false, 'message' => 'AI key not configured; use the built-in website commands or add a free Gemini or Groq key in api/config.php for full AI control.', 'config' => $config, 'createdPages' => []]);
  }
  $j = fn($k, $def) => enc($b->$k ?? $def);
  $selected = (string)($b->selectedSectionId ?? '') ?: 'none';
  $prompt = file_get_contents(__DIR__ . '/home_editor_prompt.txt')
    . "\n\nCurrent config:\n" . $j('config', new stdClass())
    . "\nCurrent CMS pages:\n" . $j('pages', new stdClass())
    . "\nCurrent navigation:\n" . $j('navigationConfig', new stdClass())
    . "\nCurrent settings:\n" . $j('settings', new stdClass())
    . "\nCurrent banners:\n" . $j('bannerAds', [])
    . "\nCurrent offers:\n" . $j('offers', [])
    . "\nCurrent projects:\n" . $j('projects', [])
    . "\nCurrent properties:\n" . $j('allProperties', [])
    . "\nCurrent realtors:\n" . $j('realtors', [])
    . "\nCurrent club cards config:\n" . $j('clubCardsConfig', new stdClass())
    . "\nCurrent media library metadata:\n" . $j('mediaLibrary', [])
    . "\nCurrent blogs:\n" . $j('cmsBlogs', [])
    . "\nCurrent training blogs:\n" . $j('trainingBlogs', [])
    . "\nCurrent knowledge hub config:\n" . $j('knowledgeHubConfig', new stdClass())
    . "\nCurrent service overrides:\n" . $j('customServiceDetails', new stdClass())
    . "\nSelected section:\n$selected\nAdministrator instruction:\n$instruction";

  $parts = fn(string $text) => array_values(array_filter([
    ['text' => $text],
    (get($image, 'data') && get($image, 'mimeType')) ? ['inlineData' => ['data' => (string)$image->data, 'mimeType' => (string)$image->mimeType]] : null,
  ]));

  try {
    $parsed = parse_ai_json(ai_generate([['role' => 'user', 'parts' => $parts($prompt)]], ['responseMimeType' => 'application/json', 'temperature' => 0.1]));
  } catch (Throwable $first) {
    try {
      $retry = $prompt . "\n\nIMPORTANT RETRY:\nYour previous output was not valid JSON. Return ONLY one valid JSON object.\nDo not use markdown fences. Do not add commentary before or after the object.\nUse exactly these top-level keys:\nmessage, needsClarification, config, createdPages, deletedPages, pageUpdates, navigationConfig, settings, bannerAds, offers, projects, properties, realtors, cmsBlogs, trainingBlogs, mediaLibrary, clubCardsConfig, knowledgeHubConfig, customServiceDetails.\nIf no value changes, use an empty array/object or null as appropriate.";
      $parsed = parse_ai_json(ai_generate([['role' => 'user', 'parts' => $parts($retry)]], ['responseMimeType' => 'application/json', 'temperature' => 0]));
    } catch (Throwable $e) {
      respond(422, ['configured' => true, 'error' => 'AI returned an invalid response. Please try the same command again.', 'details' => $e->getMessage()]);
    }
  }
  $arr = fn($k) => is_array($parsed->$k ?? null) ? $parsed->$k : [];
  $objOrNull = fn($k) => $parsed->$k ?? null;
  respond(200, [
    'configured' => true,
    'needsClarification' => (bool)($parsed->needsClarification ?? false),
    'message' => $parsed->message ?? 'Website updated by AI.',
    'config' => $parsed->config ?? $config,
    'createdPages' => $arr('createdPages'), 'deletedPages' => $arr('deletedPages'),
    'pageUpdates' => $parsed->pageUpdates ?? new stdClass(),
    'navigationConfig' => $objOrNull('navigationConfig'), 'settings' => $objOrNull('settings'),
    'bannerAds' => $arr('bannerAds'), 'offers' => $arr('offers'), 'projects' => $arr('projects'),
    'properties' => $arr('properties'), 'realtors' => $arr('realtors'), 'cmsBlogs' => $arr('cmsBlogs'),
    'trainingBlogs' => $arr('trainingBlogs'), 'mediaLibrary' => $arr('mediaLibrary'),
    'clubCardsConfig' => $objOrNull('clubCardsConfig'), 'knowledgeHubConfig' => $objOrNull('knowledgeHubConfig'),
    'customServiceDetails' => is_object($parsed->customServiceDetails ?? null) ? $parsed->customServiceDetails : new stdClass(),
  ]);
}
