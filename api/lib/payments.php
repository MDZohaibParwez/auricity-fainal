<?php
// Online payment for listing packages (Razorpay) and the GST invoice of each payment.
//
//  * The amount always comes from the package list on this server, never from the browser.
//  * A package starts only after Razorpay itself says that the payment is captured
//    (signed webhook, or this server asking Razorpay's API).
//  * Every captured payment gets its invoice in the same database transaction, so
//    invoice numbers have no gaps and no payment is without a bill.
//  * Card / UPI details are typed on Razorpay's own window and never reach this server.
//
// Off by default. It opens only when the three razorpay_* lines are filled in
// api/config.php, the GST details are complete and the admin switches it on.
// With test keys (rzp_test_...) only a signed-in admin can pay, and bills carry a
// separate TEST number series.
declare(strict_types=1);

const PAY_SETTINGS_KEY = '_payment_settings';
const PAY_PAID = ['paid', 'part_refunded', 'refunded'];
const GST_STATES = ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi',
  '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram',
  '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
  '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala',
  '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh'];

// ---------------------------------------------------------------------------
// Tables and rows
// ---------------------------------------------------------------------------
function pay_db(): PDO {
  static $ready = false;
  $pdo = db();
  if ($ready) return $pdo;
  try { $pdo->query('SELECT 1 FROM auricity_payment_events LIMIT 1')->fetchAll(); $ready = true; return $pdo; } catch (PDOException $e) { /* first use: create below */ }
  $end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_payments (
    id VARCHAR(40) NOT NULL PRIMARY KEY, order_id VARCHAR(64) NOT NULL, payment_id VARCHAR(64) NULL, mode VARCHAR(8) NOT NULL, status VARCHAR(20) NOT NULL,
    buyer VARCHAR(220) NOT NULL, grp VARCHAR(12) NOT NULL, package_id VARCHAR(40) NOT NULL, target VARCHAR(200) NOT NULL DEFAULT '', amount INT NOT NULL, refunded INT NOT NULL DEFAULT 0,
    data LONGTEXT NOT NULL, created_at BIGINT NOT NULL, paid_at BIGINT NULL,
    UNIQUE KEY uq_pay_order (order_id), KEY idx_pay_payment (payment_id), KEY idx_pay_buyer (buyer, created_at), KEY idx_pay_created (created_at)
  )$end");
  // One row per series (financial year); locked while a number is taken.
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_invoice_counters (series VARCHAR(16) NOT NULL PRIMARY KEY, last_no INT NOT NULL)$end");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_invoices (
    number VARCHAR(16) NOT NULL PRIMARY KEY, series VARCHAR(16) NOT NULL, seq INT NOT NULL, payment_ref VARCHAR(40) NOT NULL, access_key CHAR(32) NOT NULL,
    data LONGTEXT NOT NULL, created_at BIGINT NOT NULL,
    UNIQUE KEY uq_inv_seq (series, seq), UNIQUE KEY uq_inv_payment (payment_ref), UNIQUE KEY uq_inv_access (access_key)
  )$end");
  $pdo->exec("CREATE TABLE IF NOT EXISTS auricity_payment_events (event_id VARCHAR(80) NOT NULL PRIMARY KEY, event VARCHAR(60) NOT NULL, order_id VARCHAR(64) NULL, created_at BIGINT NOT NULL)$end");
  $ready = true;
  return $pdo;
}

function pay_decode($r): ?array {
  if (!$r) return null;
  $r['data'] = dec((string)$r['data']);
  $r['amount'] = (int)$r['amount']; $r['refunded'] = (int)$r['refunded'];
  return $r;
}
function pay_find(string $column, string $value, bool $lock = false): ?array {
  $st = pay_db()->prepare("SELECT * FROM auricity_payments WHERE $column = ?" . ($lock ? ' FOR UPDATE' : ''));
  $st->execute([$value]);
  return pay_decode($st->fetch());
}
function pay_save(array $r): void {
  pay_db()->prepare('UPDATE auricity_payments SET payment_id = ?, status = ?, refunded = ?, data = ?, paid_at = ? WHERE id = ?')
    ->execute([$r['payment_id'], $r['status'], $r['refunded'], enc($r['data']), $r['paid_at'], $r['id']]);
}
function pay_lock_clash(Throwable $e): bool { return $e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true); }
/** Change a payment row while it is locked. $fn gets the row and returns it (or null for no change). */
function pay_change(string $id, callable $fn): ?array {
  $pdo = pay_db();
  for ($try = 1; ; $try++) {
    $pdo->beginTransaction();
    try {
      $row = pay_find('id', $id, true);
      if ($row && ($next = $fn($row))) { pay_save($next); $row = $next; }
      $pdo->commit();
      return $row;
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      // Another payment held the same rows: everything was undone, so simply do it again.
      if ($try < 5 && pay_lock_clash($e)) { usleep(random_int(20, 120) * 1000); continue; }
      throw $e;
    }
  }
}
function pay_invoice_row(string $column, string $value): ?array {
  $st = pay_db()->prepare("SELECT * FROM auricity_invoices WHERE $column = ?");
  $st->execute([$value]);
  $r = $st->fetch();
  if (!$r) return null;
  $r['data'] = dec((string)$r['data']);
  return $r;
}

// ---------------------------------------------------------------------------
// Settings (admin panel → Payments & GST bills)
// ---------------------------------------------------------------------------
function pay_settings(): object {
  $s = doc_get(PAY_SETTINGS_KEY);
  $s = is_object($s) ? $s : new stdClass();
  // Business details as the owner sent them in the website policies (29 Dec 2026).
  $defaults = ['enabled' => false, 'gstRate' => null, 'sac' => '', 'prefix' => 'AUR', 'itemText' => 'Online listing package on auricity.com',
    'businessName' => 'Auricity Developers', 'proprietor' => 'Vinod A. Sonawane', 'address' => 'Oasis Insignia, Chhatrapati Sambhajinagar, Maharashtra – 431001, India',
    'gstin' => '27BPYPS4772R2ZA', 'phone' => '+91 8010506030', 'email' => 'auricity1@gmail.com'];
  $out = new stdClass();
  foreach ($defaults as $k => $v) $out->$k = $s->$k ?? $v;
  return $out;
}

/** The GST rate that comes on top of every package price (null = not filled in yet). */
function pay_gst_rate(): ?float {
  try { $r = pay_settings()->gstRate; return is_numeric($r) && $r > 0 ? (float)$r : null; } catch (Throwable $e) { return null; }
}

function gstin_problem(string $g): ?string {
  if (!preg_match('/^(\d{2})[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g, $m) || !isset(GST_STATES[$m[1]])) return 'GSTIN 15 characters ka hota hai, jaise 27ABCDE1234F1Z5.';
  $c = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'; $sum = 0;
  for ($i = 0; $i < 14; $i++) { $v = strpos($c, $g[$i]) * ($i % 2 ? 2 : 1); $sum += intdiv($v, 36) + $v % 36; }
  return $c[(36 - $sum % 36) % 36] === $g[14] ? null : 'GSTIN ka aakhri akshar match nahi karta, dobara dekh kar likhein.';
}

function rzp_cfg(string $k): string { return trim((string)(config()["razorpay_$k"] ?? '')); }
function pay_mode(): string { return strpos(rzp_cfg('key_id'), 'rzp_live_') === 0 ? 'live' : 'test'; }

/** What is still missing before payments can be switched on. */
function pay_problems(?object $s = null): array {
  $s = $s ?? pay_settings();
  $p = [];
  if (!preg_match('/^rzp_(test|live)_[A-Za-z0-9]{6,}$/', rzp_cfg('key_id'))) $p[] = 'api/config.php mein razorpay_key_id bharna baaki hai (rzp_live_... ya rzp_test_...).';
  if (rzp_cfg('key_secret') === '') $p[] = 'api/config.php mein razorpay_key_secret bharna baaki hai.';
  if (strlen(rzp_cfg('webhook_secret')) < 12) $p[] = 'api/config.php mein razorpay_webhook_secret bharna baaki hai (kam se kam 12 characters).';
  if (!is_numeric($s->gstRate) || $s->gstRate <= 0) $p[] = 'GST rate bharna baaki hai (CA se pooch kar).';
  if (!preg_match('/^99\d{4}$/', (string)$s->sac)) $p[] = 'SAC code bharna baaki hai (6 digit, 99 se shuru; CA se pooch kar).';
  if (gstin_problem((string)$s->gstin)) $p[] = 'Business ka GSTIN sahi nahi hai.';
  if (trim((string)$s->businessName) === '' || trim((string)$s->address) === '') $p[] = 'Business ka naam aur address bharna baaki hai.';
  if (!function_exists('curl_init')) $p[] = 'Hosting par PHP curl band hai.';
  return $p;
}

/** Can this visitor pay online right now? */
function payments_open(): bool {
  try {
    $s = pay_settings();
    if ($s->enabled !== true || pay_problems($s)) return false;
    return pay_mode() === 'live' || principal()['admin'];   // test keys: only the admin tries it
  } catch (Throwable $e) { return false; }
}

// ---------------------------------------------------------------------------
// Razorpay
// ---------------------------------------------------------------------------
/** @return array{0:int, 1:?object} HTTP code (0 = no connection) and the answer */
function rzp_call(string $method, string $path, ?array $body = null): array {
  $base = rtrim((string)(config()['razorpay_api_base'] ?? '') ?: 'https://api.razorpay.com/v1', '/');
  $ch = curl_init($base . $path);
  $o = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_USERPWD => rzp_cfg('key_id') . ':' . rzp_cfg('key_secret'), CURLOPT_HTTPHEADER => ['Content-Type: application/json']];
  if ($body !== null) $o[CURLOPT_POSTFIELDS] = enc($body);
  curl_setopt_array($ch, $o);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  if ($raw === false) error_log('[auricity pay] Razorpay not reachable: ' . curl_error($ch));
  curl_close($ch);
  $d = is_string($raw) ? dec($raw) : null;
  if ($code >= 400) error_log("[auricity pay] Razorpay $method $path: HTTP $code " . substr((string)get($d, 'error', 'description'), 0, 200));
  return [$raw === false ? 0 : $code, is_object($d) ? $d : null];
}

/** An authorised payment is money on hold: capture it (does nothing when Razorpay captures by itself). */
function rzp_capture(object $payment, int $amount): object {
  [$code, $d] = rzp_call('POST', '/payments/' . rawurlencode((string)$payment->id) . '/capture', ['amount' => $amount, 'currency' => 'INR']);
  if ($code === 200 && $d) return $d;
  [$code, $d] = rzp_call('GET', '/payments/' . rawurlencode((string)$payment->id));   // captured meanwhile?
  return $code === 200 && $d ? $d : $payment;
}

/** Ask Razorpay what happened to this order and act on it. */
function pay_refresh(array $row): array {
  if (in_array($row['status'], PAY_PAID, true) || $row['mode'] !== pay_mode()) return $row;
  [$code, $d] = rzp_call('GET', '/orders/' . rawurlencode($row['order_id']) . '/payments');
  $items = $code === 200 && is_array($d->items ?? null) ? $d->items : [];
  foreach (['captured', 'authorized'] as $want) foreach ($items as $p) {
    if (($p->status ?? '') !== $want) continue;
    if ($want === 'authorized' && (int)($p->amount ?? 0) === $row['amount']) $p = rzp_capture($p, $row['amount']);
    if (($p->status ?? '') === 'captured') return pay_settle($row['id'], $p) ?? $row;
  }
  return pay_find('id', $row['id']) ?? $row;
}

// ---------------------------------------------------------------------------
// A captured payment: invoice + package, exactly once
// ---------------------------------------------------------------------------
/** $payment is Razorpay's payment entity, from its API or from a signed webhook. */
function pay_settle(string $id, object $payment): ?array {
  $pdo = pay_db();
  return pay_change($id, function (array $r) use ($payment, $pdo): ?array {
    $d = $r['data'];
    $pid = (string)($payment->id ?? '');
    if (in_array($r['status'], PAY_PAID, true)) {
      if ($pid === '' || $pid === $r['payment_id'] || in_array($pid, $d->extraPayments ?? [], true)) return null;   // same news again
      $d->extraPayments = array_merge($d->extraPayments ?? [], [$pid]);   // a second payment for the same order: to be refunded
      return $r;
    }
    if (($payment->status ?? '') !== 'captured' || $pid === '') return null;
    $r['payment_id'] = $pid;
    if (($payment->order_id ?? '') !== $r['order_id'] || ($payment->currency ?? '') !== 'INR' || (int)($payment->amount ?? 0) !== $r['amount']) {
      $r['status'] = 'review';
      $d->problem = 'Razorpay par mili rakam order se match nahi karti, isliye package chalu nahi hua. Razorpay dashboard mein payment dekhein.';
      return $r;
    }
    $r['status'] = 'paid';
    $r['paid_at'] = now_ms();
    $d->method = (string)($payment->method ?? '');
    unset($d->problem, $d->lastError);
    pay_make_invoice($r);
    // The money is received and billed in any case; a package that can't start is left to the admin.
    $pdo->exec('SAVEPOINT activate');
    try { $d->activation = pay_activate($r); }
    catch (Throwable $e) {
      if (pay_lock_clash($e)) throw $e;   // the database already undid everything: do it again from the start
      $pdo->exec('ROLLBACK TO SAVEPOINT activate');
      error_log('[auricity pay] activation: ' . $e->getMessage());
      $d->activation = (object)['state' => 'needs_admin', 'message' => $e instanceof PayStop ? $e->getMessage() : 'Package apne aap chalu nahi hua. Auricity team ise chalu karegi.'];
    }
    return $r;
  });
}
class PayStop extends RuntimeException {}

/** One saved item, locked until the payment is written. */
function pay_item(string $key, string $id): ?object {
  $st = db()->prepare('SELECT v FROM auricity_records WHERE k = ? AND id = ? FOR UPDATE');
  $st->execute([$key, $id]);
  $v = $st->fetchColumn();
  $o = $v === false ? null : dec((string)$v);
  return is_object($o) ? $o : null;
}

/** Same package still running: the new days are added at the end. Otherwise they start now. */
function pay_until($currentPackage, $currentExpiry, string $newPackage, int $days): string {
  $t = is_string($currentExpiry) ? strtotime($currentExpiry) : false;
  $from = $currentPackage === $newPackage && $t && $t > time() ? $t : time();
  return gmdate('Y-m-d\TH:i:s.000\Z', $from + $days * 86400);
}

function pay_activate(array $r): object {
  $d = $r['data']; $pk = $r['package_id']; $days = (int)$d->package->days;
  // The limits went down between the order and the payment: they get what they paid for.
  $bought = get_object_vars($d->package);
  $keep = fn(string $until) => ($now = package_find($r['grp'], $pk)) && package_is_lower($r['grp'], $now, $bought + $now) ? package_terms_add([[$r['grp'], $r['target'], $bought + $now, $until]]) : null;
  if ($r['grp'] === 'broker') {
    $key = ACCOUNT_KEYS['broker'];
    $a = pay_item($key, $r['target']);
    if (!$a) throw new PayStop('Broker account nahi mila.');
    $a->packageExpiry = pay_until(get($a, 'package'), get($a, 'packageExpiry'), $pk, $days);
    $a->package = $pk; $a->packageSetAt = now_iso(); $a->packageRef = $r['id'];
    records_upsert($key, [['id' => $r['target'], 'value' => $a]]);
    $keep($a->packageExpiry);
    broker_package_sync($r['target']);
    return (object)['state' => 'active', 'until' => $a->packageExpiry];
  }
  if ($r['grp'] === 'owner') {
    $v = pay_item('auricity_properties', $r['target']);
    if (!$v) throw new PayStop('Jis listing ke liye payment hua wo ab nahi hai.');
    $approved = (get($v, 'approvalStatus') ?? 'approved') === 'approved';
    $until = $approved ? pay_until(get($v, 'listingPackage'), get($v, 'expiresAt'), $pk, $days) : null;
    $v->listingPackage = $pk; $v->packageRef = $r['id'];
    if ($until) { $v->expiresAt = $until; $v->approvedAt = $v->approvedAt ?? now_iso(); } else unset($v->expiresAt);   // the days start when the admin approves
    records_upsert('auricity_properties', [['id' => $r['target'], 'value' => $v]]);
    $keep($until ?? iso_in_days($days + 90));
    return $until ? (object)['state' => 'active', 'until' => $until] : (object)['state' => 'waiting_approval', 'message' => 'Listing approve hote hi package ke din shuru honge.'];
  }
  $ids = is_array($d->projects ?? null) ? $d->projects : [];
  if (!$ids) return (object)['state' => 'needs_project', 'message' => 'Auricity team aapka project website par jodegi, package ke din tabhi se shuru honge.'];
  return pay_apply_projects($r, $ids, null);
}

/** Put a builder payment's package on these projects. $until = keep this end date (projects added later). */
function pay_apply_projects(array $r, array $ids, ?string $until): object {
  $pkg = $r['data']->package; $last = $until;
  foreach ($ids as $id) {
    $v = pay_item('auricity_projects', (string)$id);
    if (!$v) throw new PayStop('Project nahi mila: ' . $id);
    $v->packageExpiry = $until ?? pay_until(get($v, 'builderPackage'), get($v, 'packageExpiry'), $r['package_id'], (int)$pkg->days);
    $v->builderPackage = $r['package_id']; $v->packageRef = $r['id'];
    if (!empty($pkg->featured)) $v->featured = true;
    records_upsert('auricity_projects', [['id' => (string)$id, 'value' => $v]]);
    $last = $v->packageExpiry;
  }
  return (object)['state' => 'active', 'until' => $last];
}

/** Fields that belong to an online payment. An admin tab opened before the payment must not undo them. */
const PAID_PACKAGE_FIELDS = [
  'auricity_broker_applications_v1' => ['package', 'packageExpiry', 'packageSetAt', 'packageRef'],
  'auricity_properties' => ['listingPackage', 'expiresAt', 'approvedAt', 'packageRef'],
  'auricity_projects' => ['builderPackage', 'packageExpiry', 'packageRef'],
];
function pay_keep_package(string $key, $prev, object $next): object {
  $ref = get($prev, 'packageRef');
  if (!$ref || !isset(PAID_PACKAGE_FIELDS[$key]) || get($next, 'packageRef') === $ref) return $next;
  foreach (PAID_PACKAGE_FIELDS[$key] as $f) { if (property_exists($prev, $f)) $next->$f = $prev->$f; else unset($next->$f); }
  return $next;
}

// ---------------------------------------------------------------------------
// GST invoice
// ---------------------------------------------------------------------------
/** GST on top of the package price (paise): price = taxable value, total = price + tax. Same sums as gstOn() in src/utils/packages.ts. */
function gst_add(int $price, float $rate, bool $sameState): array {
  $r = (int)round($rate * 100);
  if ($sameState) { $half = intdiv($price * $r + 10000, 20000); return ['taxable' => $price, 'cgst' => $half, 'sgst' => $half, 'igst' => 0]; }
  return ['taxable' => $price, 'cgst' => 0, 'sgst' => 0, 'igst' => intdiv($price * $r + 5000, 10000)];
}
/** Orders made before 31 Dec 2026 had the GST inside the price: split that amount (paise). CGST and SGST are always equal. */
function gst_split(int $total, float $rate, bool $sameState): array {
  if ($sameState) { $half = (int)round($total * $rate / (2 * (100 + $rate))); return ['taxable' => $total - 2 * $half, 'cgst' => $half, 'sgst' => $half, 'igst' => 0]; }
  $tax = (int)round($total * $rate / (100 + $rate));
  return ['taxable' => $total - $tax, 'cgst' => 0, 'sgst' => 0, 'igst' => $tax];
}
/** Indian financial year of a moment, e.g. "26-27". */
function gst_year(int $ms): string {
  $t = intdiv($ms, 1000) + 19800; $y = (int)gmdate('Y', $t); if ((int)gmdate('n', $t) < 4) $y--;
  return sprintf('%02d-%02d', $y % 100, ($y + 1) % 100);
}

/** The validity in the same words as the packages page (validityText), with the exact days. */
function pay_validity(int $d): string {
  $n = $d % 365 === 0 ? intdiv($d, 365) : ($d > 30 && $d % 30 === 0 ? intdiv($d, 30) : 0);
  return $n ? $n . ($d % 365 === 0 ? ' year' : ' month') . ($n > 1 ? 's' : '') . " ($d days)" : "$d days";
}

function pay_invoice_data(array $r, string $number, object $s): object {
  $c = $r['data']->customer; $pkg = $r['data']->package;
  $rate = (float)$s->gstRate; $home = substr((string)$s->gstin, 0, 2);
  // The tax was worked out when the order was made, and that is what the customer paid.
  $tax = $r['data']->tax ?? null;
  if ($tax && $tax->taxable + $tax->cgst + $tax->sgst + $tax->igst === $r['amount']) $rate = (float)$r['data']->gst->rate;
  else $tax = (object)gst_split($r['amount'], $rate, $c->state === $home);
  return (object)['number' => $number, 'date' => gmdate('Y-m-d', intdiv((int)$r['paid_at'], 1000) + 19800),
    'seller' => (object)['name' => $s->businessName, 'proprietor' => $s->proprietor, 'address' => $s->address, 'gstin' => $s->gstin, 'phone' => $s->phone, 'email' => $s->email, 'state' => $home],
    'buyer' => (object)['name' => $c->name, 'company' => $c->company ?? '', 'address' => $c->address, 'gstin' => $c->gstin ?? '', 'phone' => $c->phone, 'email' => $c->email, 'state' => $c->state],
    'item' => (object)['text' => $s->itemText . ': ' . ucfirst($r['grp']) . ' ' . $pkg->name . ', ' . pay_validity((int)$pkg->days), 'for' => (string)($r['data']->targetName ?? ''), 'sac' => $s->sac],
    'rate' => $rate, 'total' => $r['amount'], 'tax' => $tax,
    'payment' => (object)['id' => $r['payment_id'], 'order' => $r['order_id'], 'method' => $r['data']->method ?? ''], 'test' => $r['mode'] !== 'live'];
}

/** Takes the next number and writes the bill, inside the payment's own transaction. */
function pay_make_invoice(array $r): void {
  $pdo = pay_db();
  $s = pay_settings();
  // The settings may have been emptied after the order was made: use what was valid then.
  if (!is_numeric($s->gstRate) || $s->gstRate <= 0) $s->gstRate = $r['data']->gst->rate;
  if ((string)$s->sac === '') $s->sac = $r['data']->gst->sac;
  $prefix = $r['mode'] === 'live' ? (string)$s->prefix : 'TEST';
  $series = $prefix . '/' . gst_year((int)$r['paid_at']);
  // Locks the series row until this payment is written, so two payments never share or skip a number.
  $pdo->prepare('INSERT INTO auricity_invoice_counters (series, last_no) VALUES (?, 1) ON DUPLICATE KEY UPDATE last_no = last_no + 1')->execute([$series]);
  $st = $pdo->prepare('SELECT last_no FROM auricity_invoice_counters WHERE series = ? FOR UPDATE');
  $st->execute([$series]);
  $seq = (int)$st->fetchColumn();
  $number = $series . '/' . sprintf('%05d', $seq);
  $pdo->prepare('INSERT INTO auricity_invoices (number, series, seq, payment_ref, access_key, data, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$number, $series, $seq, $r['id'], bin2hex(random_bytes(16)), enc(pay_invoice_data($r, $number, $s)), now_ms()]);
}

function rupees(int $paise): string {
  $n = intdiv($paise, 100); $s = (string)$n;
  if ($n >= 1000) $s = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($s, 0, -3)) . ',' . substr($s, -3);
  return $s . '.' . sprintf('%02d', $paise % 100);
}
function rupees_in_words(int $paise): string {
  $one = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
  $ten = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
  $two = fn(int $n): string => $n < 20 ? $one[$n] : trim($ten[intdiv($n, 10)] . ' ' . $one[$n % 10]);
  $words = function (int $n) use (&$words, $two, $one): string {
    $out = [];
    foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $div => $name) {
      if ($n >= $div) { $q = intdiv($n, $div); $out[] = ($q > 99 ? $words($q) : $two($q)) . " $name"; $n %= $div; }
    }
    if ($n) $out[] = $two($n);
    return implode(' ', $out);
  };
  $r = intdiv($paise, 100); $p = $paise % 100;
  return 'Rupees ' . ($r ? $words($r) : 'Zero') . ($p ? ' and ' . $two($p) . ' Paise' : '') . ' Only';
}

/** The Auricity logo inside the page itself: the sample opens as a blob and saved bills must keep it. */
function pay_logo(): string {
  $png = @file_get_contents(__DIR__ . '/invoice-logo.png');
  return $png ? '<img class="logo" alt="Auricity" width="720" height="267" src="data:image/png;base64,' . base64_encode($png) . '">' : '';
}
/** The bill as a page: A4 for print and PDF, one column on a phone. Colours are the logo's own blue and orange. */
function pay_invoice_html(object $i, bool $sample = false): string {
  $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $state = fn($c) => $c . '-' . (GST_STATES[$c] ?? '');
  $rate = fn(float $r) => rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.') . '%';
  $t = $i->tax; $intra = $t->igst === 0; $half = $rate($i->rate / 2);
  $row = fn(string $k, int $paise) => "<tr><td>$k</td><td>₹" . rupees($paise) . '</td></tr>';
  $taxRows = $intra ? $row("CGST $half", $t->cgst) . $row("SGST $half", $t->sgst) : $row('IGST ' . $rate($i->rate), $t->igst);
  $mark = $sample ? 'SAMPLE: ye asli bill nahi hai' : ($i->test ? 'TEST: Razorpay test mode, ye asli bill nahi hai' : '');
  $line = fn(string $k, $v) => trim((string)$v) === '' ? '' : "<div class=\"kv\"><span>$k</span><b>{$e($v)}</b></div>";
  $text = fn($v) => trim((string)$v) === '' ? '' : "<div>{$e($v)}</div>";
  $fact = fn(string $k, $v) => "<div><span>$k</span><b>{$e($v)}</b></div>";
  $s = $i->seller; $b = $i->buyer;
  $css = <<<'CSS'
:root{--blue:#17517c;--deep:#0b2f4c;--orange:#d84a27;--soft:#eef4f8;--line:#d5e0e8;--ink:#16232e;--grey:#5b6b78}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;background:#e6ecf1;color:var(--ink);font:13.5px/1.5 "Segoe UI",system-ui,-apple-system,Roboto,"Helvetica Neue",Arial,sans-serif}
.go{display:block;margin:20px auto 0;background:var(--orange);color:#fff;border:0;border-radius:8px;padding:12px 24px;font:700 14px "Segoe UI",system-ui,sans-serif;cursor:pointer}
.sheet{position:relative;display:flex;flex-direction:column;width:210mm;max-width:calc(100% - 24px);min-height:296.8mm;margin:20px auto;background:#fff;box-shadow:0 6px 30px rgba(11,47,76,.18);overflow:hidden;overflow-wrap:anywhere}
.bar{height:9px;background:linear-gradient(90deg,var(--blue) 0 72%,var(--orange) 72% 100%)}
.in{flex:1;display:flex;flex-direction:column;padding:26px 38px 22px}
.top{display:flex;justify-content:space-between;align-items:center;gap:24px}
.logo{display:block;width:232px;height:auto}
.kind{text-align:right}.kind h1{margin:0;color:var(--blue);font-size:29px;line-height:1.15;font-weight:800;letter-spacing:.05em}
.kind div{display:inline-block;margin-top:7px;padding:2px 10px;border:1px solid var(--orange);border-radius:99px;color:var(--orange);font-size:11px;font-weight:600}
.facts{display:grid;grid-template-columns:1.25fr .9fr 1.25fr .85fr;margin:22px 0;background:var(--blue);border-left:6px solid var(--orange);color:#fff}
.facts>div{padding:11px 14px;border-left:1px solid rgba(255,255,255,.22)}.facts>div:first-child{border-left:0}
.facts span{display:block;font-size:11px;color:#c9dbe8}.facts b{font-size:14px}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.card{border:1px solid var(--line);border-top:3px solid var(--blue);padding:13px 16px 14px}.card.to{border-top-color:var(--orange)}
h2{margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--blue)}.to h2{color:var(--orange)}
.who{font-size:16px;font-weight:700;color:var(--deep);line-height:1.35}
.kv{display:flex;gap:8px;margin-top:2px}.kv span{flex:0 0 62px;color:var(--grey)}.kv b{font-weight:600;min-width:0}.card div:not(.kv)+.kv{margin-top:8px}
table{width:100%;border-collapse:separate;border-spacing:0}
.items{margin-top:22px}.items th{background:var(--blue);color:#fff;font-size:12px;font-weight:600;text-align:left;padding:10px 14px}
.items td{padding:15px 14px;border-bottom:1px solid var(--line);vertical-align:top}.items td:first-child{font-weight:600}
.items small{display:block;margin-top:3px;font-size:12.5px;font-weight:400;color:var(--grey)}.n{text-align:right!important}.items th+th,.items td+td{white-space:nowrap;overflow-wrap:normal;width:1%;padding-left:22px}
.end{display:grid;grid-template-columns:1fr 292px;gap:28px;margin-top:22px;align-items:start}
.words{background:var(--soft);border-left:4px solid var(--blue);padding:11px 14px;margin-bottom:16px}.words b{color:var(--deep)}
.pay .kv span{flex-basis:92px}
.sum td{padding:7px 14px;border-bottom:1px solid var(--line)}.sum td:last-child{text-align:right;white-space:nowrap;font-weight:600}
.sum .all td{background:var(--blue);color:#fff;border:0;padding:12px 14px;font-size:14px;font-weight:700}.sum .all td:last-child{font-size:19px;box-shadow:inset -6px 0 0 var(--orange);padding-right:20px}
.foot{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-top:auto;padding-top:34px;font-size:12px;color:var(--grey)}.foot b{color:var(--deep);font-size:13.5px}
.base{display:flex;flex-wrap:wrap;gap:4px 26px;background:var(--deep);color:#fff;padding:11px 38px;font-size:12px}
.mark{background:#fef3c7;border:1px solid #f59e0b;color:#92400e;font-weight:700;padding:8px 12px;margin-bottom:18px;text-align:center}
@media screen and (max-width:640px){body{background:#fff}.sheet{width:auto;max-width:none;min-height:0;margin:16px 0 0;box-shadow:none}.in{padding:18px 16px}
.top{flex-direction:column;align-items:flex-start;gap:14px}.logo{width:200px}.kind{text-align:left}.kind h1{font-size:24px}
.facts{grid-template-columns:1fr 1fr;margin:18px 0}.facts>div:nth-child(3){border-left:0}.facts>div{padding:9px 12px}
.cols,.end{grid-template-columns:1fr}.end{gap:18px}.sum{grid-row:1}.items th,.items td,.items th+th,.items td+td{padding:10px 9px}.foot{padding-top:24px}.base{padding:11px 16px}}
@page{size:A4;margin:0}
@media print{body{background:#fff}.go{display:none}.sheet{width:210mm;max-width:none;margin:0;box-shadow:none}.in{padding:22px 38px 16px}.facts{margin:18px 0}.items,.end{margin-top:18px}.foot{padding-top:16px}.card,.end,.facts,tr{break-inside:avoid}}
CSS;
  return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
    . "<title>Tax Invoice {$e($i->number)}</title><style>$css</style></head><body>"
    . '<button class="go" onclick="window.print()">Print / PDF save karein</button><div class="sheet"><div class="bar"></div><div class="in">'
    . ($mark !== '' ? "<div class=\"mark\">$mark</div>" : '')
    . '<div class="top">' . pay_logo() . '<div class="kind"><h1>TAX INVOICE</h1><div>Original for recipient</div></div></div>'
    . '<div class="facts">' . $fact('Invoice no.', $i->number) . $fact('Date', gmdate('d M Y', strtotime($i->date . 'T00:00:00Z'))) . $fact('Place of supply', $state($b->state)) . $fact('Reverse charge', 'No') . '</div>'
    . "<div class=\"cols\"><div class=\"card\"><h2>From</h2><div class=\"who\">{$e($s->name)}</div>" . ($s->proprietor !== '' ? "<div>Prop. {$e($s->proprietor)}</div>" : '') . $text($s->address)
    . $line('GSTIN', $s->gstin) . $line('Phone', $s->phone) . $line('Email', $s->email) . '</div>'
    . '<div class="card to"><h2>Bill to</h2><div class="who">' . $e($b->company !== '' ? $b->company : $b->name) . '</div>' . ($b->company !== '' ? $text($b->name) : '') . $text($b->address)
    . $line('GSTIN', $b->gstin ?: 'Unregistered') . $line('State', $state($b->state)) . $line('Phone', $b->phone) . $line('Email', $b->email) . '</div></div>'
    . '<table class="items"><tr><th>Description</th><th>SAC</th><th class="n">Taxable value</th></tr>'
    . "<tr><td>{$e($i->item->text)}" . ($i->item->for !== '' ? "<small>For: {$e($i->item->for)}</small>" : '') . "</td><td>{$e($i->item->sac)}</td><td class=\"n\">₹" . rupees($t->taxable) . '</td></tr></table>'
    . '<div class="end"><div><div class="words"><h2>Amount in words</h2><b>' . rupees_in_words($i->total) . '</b></div>'
    . '<div class="pay"><h2>Payment</h2>' . $line('Paid through', 'Razorpay' . ($i->payment->method !== '' ? ' (' . strtoupper($i->payment->method) . ')' : '')) . $line('Payment ID', $i->payment->id) . $line('Order ID', $i->payment->order) . '</div></div>'
    . '<table class="sum">' . $row('Taxable value', $t->taxable) . $taxRows . '<tr class="all"><td>Total (incl. GST)</td><td>₹' . rupees($i->total) . '</td></tr></table></div>'
    . "<div class=\"foot\"><div>Computer generated invoice.</div><div>For <b>{$e($s->name)}</b></div></div></div>"
    . "<div class=\"base\"><span>{$e($s->phone)}</span><span>{$e($s->email)}</span></div></div></body></html>";
}

function pay_send_html(string $html): void {
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: private, no-store');
  header('X-Robots-Tag: noindex, nofollow');
  header('Referrer-Policy: no-referrer');
  echo $html;
  exit;
}

// ---------------------------------------------------------------------------
// What the browser sees
// ---------------------------------------------------------------------------
function pay_buyers(array $p): array {
  return array_values(array_filter([$p['userId'] ? 'user:' . $p['userId'] : null, $p['brokerId'] ? 'broker:' . $p['brokerId'] : null]));
}
function pay_invoice_url(array $inv): string { return '/api/payments/invoice/' . $inv['access_key']; }

function pay_public(array $r, bool $admin = false): array {
  $d = $r['data'];
  $inv = pay_invoice_row('payment_ref', $r['id']);
  $out = ['id' => $r['id'], 'status' => $r['status'], 'test' => $r['mode'] !== 'live', 'group' => $r['grp'], 'packageId' => $r['package_id'], 'packageName' => $d->package->name, 'days' => $d->package->days,
    'for' => $d->targetName ?? '', 'amount' => $r['amount'] / 100, 'refunded' => $r['refunded'] / 100, 'createdAt' => (int)$r['created_at'], 'paidAt' => $r['paid_at'] ? (int)$r['paid_at'] : null,
    'activation' => $d->activation ?? null, 'confirming' => $r['status'] === 'created' && !empty($d->signed),
    'invoice' => $inv ? ['number' => $inv['number'], 'url' => pay_invoice_url($inv)] : null];
  if (!$admin) return $out;
  return $out + ['customer' => $d->customer, 'orderId' => $r['order_id'], 'paymentId' => $r['payment_id'], 'method' => $d->method ?? '', 'problem' => $d->problem ?? '', 'lastError' => $d->lastError ?? '',
    'extraPayments' => $d->extraPayments ?? [], 'projects' => $d->projects ?? [], 'projectLimit' => $d->package->projects ?? 0, 'tax' => $inv ? $inv['data']->tax : null];
}

function pay_rows(string $where, array $args, int $limit = 200): array {
  $st = pay_db()->prepare("SELECT * FROM auricity_payments WHERE $where ORDER BY created_at DESC LIMIT $limit");
  $st->execute($args);
  return array_map('pay_decode', $st->fetchAll());
}
/** Projects that an earlier online builder payment of this buyer runs on. */
function pay_builder_projects(array $buyers): array {
  if (!$buyers) return [];
  $rows = pay_rows("grp = 'builder' AND status = 'paid' AND buyer IN (" . implode(',', array_fill(0, count($buyers), '?')) . ')', $buyers);
  $mine = array_column($rows, 'id');
  if (!$mine) return [];
  $out = [];
  foreach (records_list('auricity_projects') as $p) if (in_array(get($p['value'], 'packageRef'), $mine, true))
    $out[] = ['id' => $p['id'], 'name' => (string)(get($p['value'], 'name') ?: get($p['value'], 'title')), 'package' => get($p['value'], 'builderPackage'), 'until' => get($p['value'], 'packageExpiry')];
  return $out;
}

// ---------------------------------------------------------------------------
// Routes
// ---------------------------------------------------------------------------
function route_payments(string $method, array $seg): void {
  $a = $seg[1] ?? ''; $b = $seg[2] ?? '';
  $n = count($seg);
  if ($method === 'POST' && $n === 2 && $a === 'webhook') route_pay_webhook();
  if ($method === 'GET' && $n === 3 && $a === 'invoice') route_pay_invoice($b);
  if ($method === 'GET' && $n === 2 && $a === 'options') route_pay_options();
  if ($method === 'POST' && $n === 2 && $a === 'order') route_pay_order();
  if ($method === 'POST' && $n === 2 && $a === 'verify') route_pay_verify();
  if ($method === 'GET' && $n === 2 && $a === 'mine') route_pay_mine();
  if ($method === 'POST' && $n === 3 && $b === 'check') route_pay_check($a);
  if ($method === 'GET' && $n === 1) route_pay_list();
  if ($method === 'PUT' && $n === 2 && $a === 'settings') route_pay_settings();
  if ($method === 'GET' && $n === 2 && $a === 'sample-invoice') route_pay_sample();
  if ($method === 'POST' && $n === 3 && $b === 'projects') route_pay_projects($a);
  fail(404, 'Not found');
}

/** Everything the checkout window needs: states for the bill, GST rate, what the signed-in person already has. */
function route_pay_options(): void {
  $p = principal();
  $s = pay_settings();
  $broker = $p['brokerId'] ? broker_account($p['brokerId']) : null;
  $last = null;
  foreach (($b = pay_buyers($p)) ? pay_rows('buyer IN (' . implode(',', array_fill(0, count($b), '?')) . ')', $b, 1) : [] as $r) $last = $r['data']->customer;
  respond(200, ['open' => payments_open(), 'test' => pay_mode() !== 'live', 'gstRate' => $s->gstRate, 'homeState' => substr((string)$s->gstin, 0, 2), 'states' => GST_STATES,
    'broker' => $broker ? ['package' => get($broker, 'package') ?? 'broker_free', 'until' => get($broker, 'packageExpiry')] : null, 'projects' => pay_builder_projects($b), 'customer' => $last]);
}

function pay_customer($c): object {
  if (!is_object($c)) fail(400, 'Bill ke liye naam aur address bharein.');
  $o = new stdClass();
  $o->name = clean_text($c->name ?? '', 120); $o->company = clean_text($c->company ?? '', 160); $o->address = clean_text($c->address ?? '', 300);
  $o->email = strtolower(clean_text($c->email ?? '', 160)); $o->gstin = strtoupper(preg_replace('/\s+/', '', (string)($c->gstin ?? '')));
  $digits = preg_replace('/\D/', '', (string)($c->phone ?? ''));
  $o->phone = strlen($digits) > 10 ? substr($digits, -10) : $digits;
  $o->state = (string)($c->state ?? '');
  if (mb_strlen($o->name) < 2) fail(400, 'Bill ke liye poora naam bharein.');
  if (!preg_match('/^[6-9]\d{9}$/', $o->phone)) fail(400, '10 digit ka mobile number bharein.');
  if (!filter_var($o->email, FILTER_VALIDATE_EMAIL)) fail(400, 'Sahi email address bharein.');
  if (mb_strlen($o->address) < 5) fail(400, 'Bill ke liye address bharein.');
  if ($o->gstin !== '') {
    if ($bad = gstin_problem($o->gstin)) fail(400, $bad);
    $o->state = substr($o->gstin, 0, 2);   // a registered buyer's state is the one in the GSTIN
  }
  if (!isset(GST_STATES[$o->state])) fail(400, 'Apna state chunein.');
  return $o;
}

function route_pay_order(): void {
  $p = principal();
  if (!payments_open()) fail(403, 'Online payment abhi available nahi hai.');
  $b = body();
  $id = (string)($b->packageId ?? '');
  $group = explode('_', $id)[0];
  $pkg = null;
  foreach (['owner', 'broker', 'builder'] as $g) if ($g === $group) foreach (packages_all()[$g] as $x) if ($x['id'] === $id) $pkg = $x;
  if (!$pkg || $pkg['price'] <= 0) fail(400, 'Ye package online payment ke liye nahi hai.');
  if ($pkg['hidden']) fail(409, 'Ye package ab band ho gaya hai. Packages page dobara kholkar doosra package chunein.');
  $data = (object)['package' => (object)$pkg];
  $priceOf = function (?string $pk) use ($group): int { foreach (packages_all()[$group] as $x) if ($x['id'] === $pk) return $x['price']; return 0; };
  // A cheaper package never replaces a dearer one that is still running.
  $running = function ($pk, $until) use ($priceOf, $pkg, $id): void {
    if ($pk && $pk !== $id && !is_past($until) && $until && $priceOf($pk) > $pkg['price']) fail(409, 'Aapka isse bada package ' . gmdate('d M Y', strtotime((string)$until) + 19800) . ' tak chalu hai. Uske baad ye package lein.');
  };

  if ($group === 'owner') {
    if (!$p['userId']) fail(401, 'Pehle apne owner account se Sign In karein.');
    $buyer = 'user:' . $p['userId']; $target = (string)($b->listingId ?? '');
    $v = null;
    foreach (records_list('auricity_properties') as $r) if ($r['id'] === $target) $v = $r['value'];
    if (!$v || get($v, 'ownerUserId') !== $p['userId']) fail(400, 'Apni wo property chunein jiske liye package lena hai.');
    if (get($v, 'approvalStatus') === 'rejected' || get($v, 'status') === 'Sold') fail(409, 'Ye listing band hai, iske liye package nahi liya ja sakta.');
    $data->targetName = mb_substr((string)get($v, 'title'), 0, 120);
    $running(get($v, 'listingPackage'), get($v, 'expiresAt'));
  } elseif ($group === 'broker') {
    if (!$p['brokerId']) fail(401, 'Pehle apne broker account se Sign In karein.');
    $buyer = 'broker:' . $p['brokerId']; $target = $p['brokerId'];
    $a = broker_account($target);
    if (!$a || get($a, 'status') !== 'approved') fail(403, 'Aapka broker account abhi approve nahi hua hai.');
    $data->targetName = '';
    $running(get($a, 'package'), get($a, 'packageExpiry'));
  } else {
    $buyers = pay_buyers($p);
    if (!$buyers) fail(401, 'Pehle Sign In karein.');
    $buyer = $buyers[0];
    if (($b->renew ?? false) === true) {
      $mine = pay_builder_projects($buyers);
      if (!$mine) fail(400, 'Renew karne ke liye koi project nahi mila.');
      if (count($mine) > $pkg['projects']) fail(409, "Aapke " . count($mine) . " project chalu hain, {$pkg['name']} package mein {$pkg['projects']} tak aate hain. Bada package chunein.");
      foreach ($mine as $m) $running($m['package'], $m['until']);
      $data->projects = array_column($mine, 'id'); $data->targetName = mb_substr(implode(', ', array_column($mine, 'name')), 0, 200);
      $target = 'renew:' . implode(',', $data->projects);
    } else {
      $data->targetName = clean_text($b->projectName ?? '', 160);
      if (mb_strlen($data->targetName) < 2) fail(400, 'Project ka naam likhein.');
      $target = 'new:' . $data->targetName;
    }
    $target = strlen($target) > 200 ? substr($target, 0, 160) . md5($target) : $target;
  }
  $data->customer = pay_customer($b->customer ?? null);
  if ((int)($b->price ?? -1) !== $pkg['price']) fail(409, 'Is package ka price badal gaya hai: ab ₹' . rupees($pkg['price'] * 100) . '. Page dobara kholein.', ['price' => $pkg['price']]);
  if (property_exists($b, 'days') && (int)$b->days !== $pkg['days']) fail(409, 'Is package ki validity badal gayi hai: ab ' . pay_validity($pkg['days']) . '. Page dobara kholein.', ['days' => $pkg['days']]);
  if (!rate_hit('pay-order', 60, 3600000)) fail(429, 'Bahut baar koshish ho gayi. Thodi der baad try karein.');
  $s = pay_settings();
  $data->gst = (object)['rate' => (float)$s->gstRate, 'sac' => $s->sac];
  $data->tax = (object)gst_add($pkg['price'] * 100, $data->gst->rate, $data->customer->state === substr((string)$s->gstin, 0, 2));
  $amount = array_sum(get_object_vars($data->tax));
  // Only the total the customer saw is charged. A page opened before the GST changed does not know it.
  if ((int)round((float)($b->total ?? 0) * 100) !== $amount) fail(409, 'Package ke price par ' . rtrim(rtrim(number_format($data->gst->rate, 2, '.', ''), '0'), '.') . '% GST alag se lagta hai: total ₹' . rupees($amount) . '. Page dobara kholein.', ['total' => $amount / 100]);

  // The same purchase was started a little earlier: maybe it is already paid, otherwise go on with that order.
  foreach (pay_rows("buyer = ? AND package_id = ? AND target = ? AND mode = ? AND status = 'created' AND created_at > ?", [$buyer, $id, $target, pay_mode(), now_ms() - 86400000], 1) as $old) {
    $old = pay_refresh($old);
    if (in_array($old['status'], PAY_PAID, true)) respond(200, ['alreadyPaid' => true, 'payment' => pay_public($old)]);
    if ($old['status'] === 'created' && $old['amount'] === $amount) {
      $old = pay_change($old['id'], function (array $r) use ($data): ?array { if ($r['status'] !== 'created') return null; foreach (get_object_vars($data) as $k => $v) $r['data']->$k = $v; return $r; });
      pay_respond_order($old, $s);
    }
  }
  $rid = 'pay-' . bin2hex(random_bytes(10));
  [$code, $o] = rzp_call('POST', '/orders', ['amount' => $amount, 'currency' => 'INR', 'receipt' => $rid, 'notes' => ['package' => $id, 'website_ref' => $rid]]);
  if ($code !== 200 || empty($o->id) || (int)($o->amount ?? 0) !== $amount) fail(502, 'Payment abhi shuru nahi ho paya. Thodi der baad dobara try karein.');
  pay_db()->prepare('INSERT INTO auricity_payments (id, order_id, mode, status, buyer, grp, package_id, target, amount, data, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$rid, (string)$o->id, pay_mode(), 'created', $buyer, $group, $id, $target, $amount, enc($data), now_ms()]);
  pay_respond_order(pay_find('id', $rid), $s);
}
function pay_respond_order(array $r, object $s): void {
  $c = $r['data']->customer;
  respond(200, ['id' => $r['id'], 'checkout' => ['key' => rzp_cfg('key_id'), 'order_id' => $r['order_id'], 'amount' => $r['amount'], 'currency' => 'INR', 'name' => $s->businessName,
    'description' => ucfirst($r['grp']) . ' ' . $r['data']->package->name . ' package, GST ke saath', 'prefill' => ['name' => $c->name, 'email' => $c->email, 'contact' => '+91' . $c->phone]]]);
}

/** The payment, if it belongs to the person asking (or the admin asks). */
function pay_mine_or_fail(string $id): array {
  $p = principal();
  $r = pay_find('id', $id);
  if (!$r || (!$p['admin'] && !in_array($r['buyer'], pay_buyers($p), true))) fail(404, 'Payment nahi mila.');
  return $r;
}

function route_pay_verify(): void {
  $b = body();
  $r = pay_mine_or_fail((string)($b->id ?? ''));
  $pid = (string)($b->razorpay_payment_id ?? '');
  // The order id is the one this server saved, not the one the browser sends.
  $want = hash_hmac('sha256', $r['order_id'] . '|' . $pid, rzp_cfg('key_secret'));
  if ($pid === '' || rzp_cfg('key_secret') === '' || !hash_equals($want, (string)($b->razorpay_signature ?? ''))) {
    error_log("[auricity pay] wrong signature for {$r['id']}");
    fail(400, 'Payment ki pakki jaankari nahi mili. Paisa kata hai to thodi der mein apne aap check ho jayega.');
  }
  $r = pay_change($r['id'], function (array $r): ?array { if ($r['status'] !== 'created') return null; $r['data']->signed = true; return $r; });
  respond(200, ['payment' => pay_public(pay_refresh($r))]);
}

function route_pay_check(string $id): void {
  $r = pay_mine_or_fail($id);
  if (!rate_hit('pay-check', 120, 3600000)) fail(429, 'Thodi der baad dobara check karein.');
  respond(200, ['payment' => pay_public(pay_refresh($r), principal()['admin'])]);
}

function route_pay_mine(): void {
  $b = pay_buyers(principal());
  if (!$b) respond(200, ['value' => []]);
  $out = [];
  foreach (pay_rows('buyer IN (' . implode(',', array_fill(0, count($b), '?')) . ')', $b, 100) as $r) {
    if ($r['status'] === 'created' && empty($r['data']->signed)) continue;   // window closed without paying
    if ($r['status'] === 'created') $r = pay_refresh($r);
    $out[] = pay_public($r);
  }
  respond(200, ['value' => $out]);
}

function route_pay_invoice(string $key): void {
  $inv = preg_match('/^[a-f0-9]{32}$/', $key) ? pay_invoice_row('access_key', $key) : null;
  if (!$inv) fail(404, 'Bill nahi mila.');
  pay_send_html(pay_invoice_html($inv['data']));
}

/** Razorpay → website. Signed with razorpay_webhook_secret; the same event may arrive many times and in any order. */
function route_pay_webhook(): void {
  $raw = (string)file_get_contents('php://input');
  $secret = rzp_cfg('webhook_secret');
  $sig = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? $_SERVER['REDIRECT_HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
  if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $sig)) fail(400, 'Wrong signature');
  $e = dec($raw);
  $event = (string)get($e, 'event');
  $eid = substr((string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? ''), 0, 80) ?: hash('sha256', $raw);
  $st = pay_db()->prepare('SELECT 1 FROM auricity_payment_events WHERE event_id = ?');
  $st->execute([$eid]);
  if ($st->fetchColumn()) respond(200, ['ok' => true, 'repeat' => true]);
  $pay = get($e, 'payload', 'payment', 'entity');
  $order = (string)(get($pay, 'order_id') ?? get($e, 'payload', 'order', 'entity', 'id') ?? '');
  $r = $order !== '' ? pay_find('order_id', $order) : null;
  if ($r && is_object($pay)) {   // orders of other apps on the same Razorpay account are ignored
    if (in_array($event, ['payment.captured', 'order.paid'], true)) pay_settle($r['id'], $pay);
    elseif ($event === 'payment.authorized') { if (!in_array($r['status'], PAY_PAID, true) && (int)($pay->amount ?? 0) === $r['amount']) pay_settle($r['id'], rzp_capture($pay, $r['amount'])); }
    elseif ($event === 'payment.failed') pay_change($r['id'], function (array $r) use ($pay): ?array {
      if ($r['status'] !== 'created') return null;
      $r['data']->lastError = mb_substr((string)($pay->error_description ?? 'Payment fail hua'), 0, 300);
      return $r;
    });
    elseif ($event === 'refund.processed') pay_change($r['id'], function (array $r) use ($pay): ?array {
      if (($pay->id ?? '') !== $r['payment_id'] || !in_array($r['status'], PAY_PAID, true)) return null;
      $r['refunded'] = max($r['refunded'], (int)($pay->amount_refunded ?? 0));
      $r['status'] = $r['refunded'] >= $r['amount'] ? 'refunded' : ($r['refunded'] > 0 ? 'part_refunded' : $r['status']);
      return $r;
    });
  }
  pay_db()->prepare('INSERT IGNORE INTO auricity_payment_events (event_id, event, order_id, created_at) VALUES (?, ?, ?, ?)')->execute([$eid, substr($event, 0, 60), $order ?: null, now_ms()]);
  respond(200, ['ok' => true]);
}

// ---- admin -------------------------------------------------------------------
function pay_site(): string { return rtrim((string)(config()['site_url'] ?? ''), '/') ?: 'https://' . preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'auricity.com')); }
function pay_admin_state(): array {
  $s = pay_settings();
  $paid = pay_db()->query("SELECT COUNT(*) n, COALESCE(SUM(amount - refunded), 0) total FROM auricity_payments WHERE mode = 'live' AND status IN ('paid', 'part_refunded', 'refunded')")->fetch();
  return ['settings' => $s, 'problems' => pay_problems($s), 'mode' => rzp_cfg('key_id') === '' ? 'none' : pay_mode(), 'on' => $s->enabled === true && !pay_problems($s),
    'webhookUrl' => pay_site() . '/api/payments/webhook', 'received' => ((int)$paid['total']) / 100, 'count' => (int)$paid['n']];
}
function route_pay_list(): void {
  require_admin();
  $rows = pay_rows('1 = 1', [], 500);
  respond(200, pay_admin_state() + ['value' => array_map(fn($r) => pay_public($r, true), $rows)]);
}
function route_pay_settings(): void {
  require_admin();
  $b = body(); $s = pay_settings();
  foreach (['businessName' => 160, 'proprietor' => 120, 'address' => 300, 'phone' => 40, 'email' => 160, 'itemText' => 120] as $k => $max) if (property_exists($b, $k)) $s->$k = clean_text($b->$k, $max);
  if (property_exists($b, 'gstin')) { $s->gstin = strtoupper(preg_replace('/\s+/', '', (string)$b->gstin)); if ($bad = gstin_problem($s->gstin)) fail(400, $bad); }
  if (property_exists($b, 'gstRate')) { $v = $b->gstRate; if ($v !== null && $v !== '' && (!is_numeric($v) || $v < 0.01 || $v > 40)) fail(400, 'GST rate 0 se bada aur 40 tak hona chahiye.'); $s->gstRate = $v === null || $v === '' ? null : round((float)$v, 2); }
  if (property_exists($b, 'sac')) { $s->sac = trim((string)$b->sac); if ($s->sac !== '' && !preg_match('/^99\d{4}$/', $s->sac)) fail(400, 'SAC code 6 digit ka hota hai aur 99 se shuru hota hai.'); }
  if (property_exists($b, 'prefix')) { $s->prefix = strtoupper(trim((string)$b->prefix)); if (!preg_match('/^[A-Z0-9]{1,4}$/', $s->prefix) || $s->prefix === 'TEST') fail(400, 'Bill number ka prefix 1 se 4 letters/numbers ka rakhein (TEST nahi).'); }
  if (property_exists($b, 'enabled')) $s->enabled = $b->enabled === true;
  if ($s->enabled && ($bad = pay_problems($s))) {
    if (property_exists($b, 'enabled') && $b->enabled === true) fail(400, 'Payment chalu nahi hua: ' . $bad[0], ['problems' => $bad]);
    $s->enabled = false;   // a needed detail was removed
  }
  doc_set(PAY_SETTINGS_KEY, $s);
  respond(200, pay_admin_state());
}
/** A bill with made-up customer details, to show the CA (and Razorpay asks for a sample invoice). */
function route_pay_sample(): void {
  require_admin();
  $s = pay_settings();
  $s->gstRate = is_numeric($s->gstRate) && $s->gstRate > 0 ? $s->gstRate : 0.0; $s->sac = $s->sac ?: '(baaki)';
  $paid = array_values(array_filter(packages_all()['broker'], fn($p) => $p['price'] > 0 && !$p['hidden']));
  $pkg = $paid[0] ?? package_get('broker', 'broker_professional');
  $tax = (object)gst_add($pkg['price'] * 100, (float)$s->gstRate, true);
  $r = ['id' => 'sample', 'payment_id' => 'pay_XXXXXXXXXXXXXX', 'order_id' => 'order_XXXXXXXXXXXXXX', 'mode' => 'live', 'grp' => 'broker', 'amount' => array_sum(get_object_vars($tax)), 'paid_at' => now_ms(),
    'data' => (object)['tax' => $tax, 'gst' => (object)['rate' => $s->gstRate], 'package' => (object)$pkg, 'method' => 'upi', 'targetName' => '', 'customer' => (object)['name' => 'Customer ka naam', 'company' => '', 'address' => 'Customer ka address, Chhatrapati Sambhajinagar', 'gstin' => '', 'phone' => '98XXXXXXXX', 'email' => 'customer@example.com', 'state' => substr((string)$s->gstin, 0, 2)]]];
  pay_send_html(pay_invoice_html(pay_invoice_data($r, $s->prefix . '/' . gst_year(now_ms()) . '/00000', $s), true));
}
/** Admin links a builder's payment to the projects it was bought for. */
function route_pay_projects(string $id): void {
  require_admin();
  $ids = array_values(array_unique(array_map('strval', is_array(body()->projectIds ?? null) ? body()->projectIds : [])));
  $r = pay_find('id', $id);
  if (!$r || $r['grp'] !== 'builder' || $r['status'] !== 'paid') fail(404, 'Builder payment nahi mila.');
  $max = (int)$r['data']->package->projects;
  if (!$ids) fail(400, 'Project chunein.');
  if (count($ids) > $max) fail(400, "{$r['data']->package->name} package mein $max project tak jud sakte hain.");
  try {
    $r = pay_change($id, function (array $r) use ($ids): array {
      $old = $r['data']->projects ?? [];
      foreach (array_diff($old, $ids) as $gone) if (($v = pay_item('auricity_projects', (string)$gone)) && get($v, 'packageRef') === $r['id']) {
        unset($v->builderPackage, $v->packageExpiry, $v->packageRef);
        records_upsert('auricity_projects', [['id' => (string)$gone, 'value' => $v]]);
      }
      $new = array_values(array_diff($ids, $old));
      $until = get($r['data'], 'activation', 'until');
      if ($new) $r['data']->activation = pay_apply_projects($r, $new, is_string($until) ? $until : null);
      $r['data']->projects = $ids;
      return $r;
    });
  } catch (PayStop $e) { fail(400, $e->getMessage()); }
  respond(200, ['payment' => pay_public($r, true)]);
}

/** Payments and bills for the admin's backup file (kept for the records; restore does not touch them). */
function pay_backup(): array {
  return ['payments' => pay_db()->query('SELECT * FROM auricity_payments ORDER BY created_at')->fetchAll(), 'invoices' => pay_db()->query('SELECT number, payment_ref, data, created_at FROM auricity_invoices ORDER BY created_at')->fetchAll()];
}
