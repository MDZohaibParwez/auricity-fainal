<?php
// MySQL storage: documents (auricity_kv), record collections (auricity_records),
// accounts (auricity_accounts) and private files (auricity_files).
declare(strict_types=1);

const COLLECTION_MARKER = '__collection_initialised__';

function doc_get(string $key) {
  $st = db()->prepare('SELECT v FROM auricity_kv WHERE k = ?');
  $st->execute([$key]);
  $v = $st->fetchColumn();
  return $v === false ? MISSING : dec((string)$v);
}
const MISSING = "\0__missing__";

function doc_set(string $key, $value): void {
  db()->prepare('INSERT INTO auricity_kv (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$key, enc($value)]);
}

function key_clear(string $key): void {
  db()->prepare('DELETE FROM auricity_kv WHERE k = ?')->execute([$key]);
  db()->prepare('DELETE FROM auricity_records WHERE k = ?')->execute([$key]);
}

/** @return array<int, array{id:string, value:mixed, createdAt:int}> newest first */
function records_list(string $key): array {
  $st = db()->prepare('SELECT id, v, created_at FROM auricity_records WHERE k = ? AND id <> ? ORDER BY created_at DESC, id');
  $st->execute([$key, COLLECTION_MARKER]);
  $out = [];
  foreach ($st as $r) $out[] = ['id' => (string)$r['id'], 'value' => dec((string)$r['v']), 'createdAt' => (int)$r['created_at']];
  return $out;
}

function collection_exists(string $key): bool {
  $st = db()->prepare('SELECT 1 FROM auricity_records WHERE k = ? LIMIT 1');
  $st->execute([$key]);
  return (bool)$st->fetchColumn();
}

function mark_collection(string $key): void {
  db()->prepare('INSERT IGNORE INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, 0)')->execute([$key, COLLECTION_MARKER, 'null']);
}

/** @param array<int, array{id:string, value:mixed}> $records */
function records_upsert(string $key, array $records): void {
  $pdo = db();
  $own = !$pdo->inTransaction();   // inside a payment the caller commits everything together
  if ($own) $pdo->beginTransaction();
  try {
    mark_collection($key);
    $st = $pdo->prepare('INSERT INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $now = now_ms();
    foreach ($records as $r) $st->execute([$key, $r['id'], enc($r['value']), $now]);
    if ($own) $pdo->commit();
  } catch (Throwable $e) {
    if ($own) $pdo->rollBack();
    throw $e;
  }
}

function records_insert_if_absent(string $key, array $records): int {
  mark_collection($key);
  $st = db()->prepare('INSERT IGNORE INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, ?)');
  $n = 0;
  $now = now_ms();
  foreach ($records as $r) { $st->execute([$key, $r['id'], enc($r['value']), $now]); $n += $st->rowCount(); }
  return $n;
}

function records_delete(string $key, array $ids): void {
  if (!$ids) return;
  mark_collection($key);
  foreach (array_chunk($ids, 200) as $chunk) {
    $in = implode(',', array_fill(0, count($chunk), '?'));
    db()->prepare("DELETE FROM auricity_records WHERE k = ? AND id IN ($in)")->execute(array_merge([$key], $chunk));
  }
}

// ---- accounts --------------------------------------------------------------
function account_get(string $kind, string $login): ?array {
  $st = db()->prepare('SELECT * FROM auricity_accounts WHERE kind = ? AND login = ?');
  $st->execute([$kind, $login]);
  $r = $st->fetch();
  return $r ?: null;
}
function account_by_ref(string $kind, string $refId): ?array {
  $st = db()->prepare('SELECT * FROM auricity_accounts WHERE kind = ? AND ref_id = ? LIMIT 1');
  $st->execute([$kind, $refId]);
  $r = $st->fetch();
  return $r ?: null;
}
function account_save(array $a): void {
  db()->prepare('INSERT INTO auricity_accounts (id, kind, login, password_hash, ref_id, created_at) VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE login = VALUES(login), password_hash = VALUES(password_hash), ref_id = VALUES(ref_id)')
    ->execute([$a['id'], $a['kind'], $a['login'], $a['password_hash'], $a['ref_id'] ?? null, $a['created_at'] ?? now_ms()]);
}
function account_delete_by_ref(string $kind, string $refId): void {
  db()->prepare('DELETE FROM auricity_accounts WHERE kind = ? AND ref_id = ?')->execute([$kind, $refId]);
}

// ---- private files (broker KYC documents) ---------------------------------
function file_put(string $id, string $mime, string $name, string $data): void {
  $st = db()->prepare('INSERT INTO auricity_files (id, mime, name, size, data) VALUES (?, ?, ?, ?, ?)');
  $st->bindValue(1, $id); $st->bindValue(2, $mime); $st->bindValue(3, $name);
  $st->bindValue(4, strlen($data), PDO::PARAM_INT); $st->bindValue(5, $data, PDO::PARAM_LOB);
  $st->execute();
}
function file_get(string $id): ?array {
  $st = db()->prepare('SELECT id, mime, name, size, data FROM auricity_files WHERE id = ?');
  $st->execute([$id]);
  $r = $st->fetch();
  return $r ?: null;
}
