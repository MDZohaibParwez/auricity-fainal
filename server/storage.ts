// Persistence layer for AURICITY.
//
// Production (MilesWeb) uses MySQL. Two shapes of data exist:
//   * "documents"   – a single JSON value per key (site settings, homepage
//                     layout, navigation, theme ...)            -> auricity_kv
//   * "collections" – arrays of records that each carry an `id` (properties,
//                     leads, projects, offers ...)              -> auricity_records
// Collections are stored one row per record so that two people saving at the
// same time (an admin editing a property while a visitor submits a lead) can
// never wipe each other's data, which the old "rewrite the whole array" model
// did.
//
// When no MySQL credentials are configured (local development) the same API
// is served from JSON files in ./data so the app still runs.
import fs from 'fs';
import path from 'path';
import mysql from 'mysql2/promise';

export interface StoredRecord {
  id: string;
  value: any;
  createdAt: number; // ms epoch, server time
}

export interface Account {
  id: string;
  kind: 'admin' | 'broker' | 'affiliate' | 'user';
  login: string; // normalised email / mobile / 'admin'
  passwordHash: string;
  refId?: string | null; // id of the related profile record
  createdAt: number;
}

export interface FileBlob {
  id: string;
  mime: string;
  name: string;
  size: number;
  data: Buffer;
}

export interface Storage {
  readonly kind: 'mysql' | 'file';
  init(): Promise<void>;
  getDoc(key: string): Promise<any | undefined>;
  setDoc(key: string, value: any): Promise<void>;
  /** Removes a key completely (document and/or collection). */
  clearKey(key: string): Promise<void>;
  listRecords(key: string): Promise<StoredRecord[]>;
  hasCollection(key: string): Promise<boolean>;
  upsertRecords(key: string, records: Array<{ id: string; value: any }>): Promise<void>;
  insertRecordsIfAbsent(key: string, records: Array<{ id: string; value: any }>): Promise<number>;
  deleteRecords(key: string, ids: string[]): Promise<void>;
  getAccount(kind: Account['kind'], login: string): Promise<Account | undefined>;
  getAccountByRef(kind: Account['kind'], refId: string): Promise<Account | undefined>;
  saveAccount(account: Account): Promise<void>;
  deleteAccountByRef(kind: Account['kind'], refId: string): Promise<void>;
  putFile(file: FileBlob): Promise<void>;
  getFile(id: string): Promise<FileBlob | undefined>;
}

const COLLECTION_MARKER = '__collection_initialised__';

// ---------------------------------------------------------------------------
// MySQL
// ---------------------------------------------------------------------------
class MySqlStorage implements Storage {
  readonly kind = 'mysql' as const;
  constructor(private pool: mysql.Pool) {}

  async init() {
    await this.pool.query(`CREATE TABLE IF NOT EXISTS auricity_kv (
      k VARCHAR(120) NOT NULL PRIMARY KEY,
      v LONGTEXT NOT NULL,
      updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);
    await this.pool.query(`CREATE TABLE IF NOT EXISTS auricity_records (
      k VARCHAR(120) NOT NULL,
      id VARCHAR(200) NOT NULL,
      v LONGTEXT NOT NULL,
      created_at BIGINT NOT NULL,
      updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
      PRIMARY KEY (k, id),
      KEY idx_records_k_created (k, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);
    await this.pool.query(`CREATE TABLE IF NOT EXISTS auricity_accounts (
      id VARCHAR(80) NOT NULL PRIMARY KEY,
      kind VARCHAR(20) NOT NULL,
      login VARCHAR(190) NOT NULL,
      password_hash VARCHAR(255) NOT NULL,
      ref_id VARCHAR(200) NULL,
      created_at BIGINT NOT NULL,
      UNIQUE KEY uq_accounts_kind_login (kind, login),
      KEY idx_accounts_ref (kind, ref_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);
    await this.pool.query(`CREATE TABLE IF NOT EXISTS auricity_files (
      id VARCHAR(80) NOT NULL PRIMARY KEY,
      mime VARCHAR(100) NOT NULL,
      name VARCHAR(255) NOT NULL,
      size INT NOT NULL,
      data LONGBLOB NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);

    // One-time migration from the previous `auricity_properties` table.
    try {
      const [legacy] = await this.pool.query(`SHOW TABLES LIKE 'auricity_properties'`);
      if ((legacy as any[]).length && !(await this.hasCollection('auricity_properties'))) {
        const [rows] = await this.pool.query('SELECT id, value, created_at FROM auricity_properties');
        const list = (rows as any[]).map(r => ({
          id: String(r.id),
          value: typeof r.value === 'string' ? JSON.parse(r.value) : r.value,
        }));
        await this.upsertRecords('auricity_properties', list);
        console.log(`[auricity] migrated ${list.length} properties from legacy table`);
      }
    } catch (err) {
      console.warn('[auricity] legacy property migration skipped:', (err as Error).message);
    }
  }

  async getDoc(key: string) {
    const [rows] = await this.pool.execute('SELECT v FROM auricity_kv WHERE k = ?', [key]);
    const row = (rows as any[])[0];
    return row ? JSON.parse(row.v) : undefined;
  }

  async setDoc(key: string, value: any) {
    await this.pool.execute(
      'INSERT INTO auricity_kv (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)',
      [key, JSON.stringify(value)]
    );
  }

  async clearKey(key: string) {
    await this.pool.execute('DELETE FROM auricity_kv WHERE k = ?', [key]);
    await this.pool.execute('DELETE FROM auricity_records WHERE k = ?', [key]);
  }

  async listRecords(key: string) {
    const [rows] = await this.pool.execute(
      'SELECT id, v, created_at FROM auricity_records WHERE k = ? AND id <> ? ORDER BY created_at DESC, id',
      [key, COLLECTION_MARKER]
    );
    return (rows as any[]).map(r => ({ id: r.id, value: JSON.parse(r.v), createdAt: Number(r.created_at) }));
  }

  async hasCollection(key: string) {
    const [rows] = await this.pool.execute('SELECT 1 FROM auricity_records WHERE k = ? LIMIT 1', [key]);
    return (rows as any[]).length > 0;
  }

  private async markCollection(conn: mysql.PoolConnection | mysql.Pool, key: string) {
    await conn.execute(
      'INSERT IGNORE INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, 0)',
      [key, COLLECTION_MARKER, 'null']
    );
  }

  async upsertRecords(key: string, records: Array<{ id: string; value: any }>) {
    const conn = await this.pool.getConnection();
    try {
      await conn.beginTransaction();
      await this.markCollection(conn, key);
      const now = Date.now();
      for (const r of records) {
        await conn.execute(
          `INSERT INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE v = VALUES(v)`,
          [key, r.id, JSON.stringify(r.value), now]
        );
      }
      await conn.commit();
    } catch (err) {
      await conn.rollback();
      throw err;
    } finally {
      conn.release();
    }
  }

  async insertRecordsIfAbsent(key: string, records: Array<{ id: string; value: any }>) {
    await this.markCollection(this.pool, key);
    let inserted = 0;
    const now = Date.now();
    for (const r of records) {
      const [res] = await this.pool.execute(
        'INSERT IGNORE INTO auricity_records (k, id, v, created_at) VALUES (?, ?, ?, ?)',
        [key, r.id, JSON.stringify(r.value), now]
      );
      inserted += (res as mysql.ResultSetHeader).affectedRows;
    }
    return inserted;
  }

  async deleteRecords(key: string, ids: string[]) {
    if (!ids.length) return;
    await this.markCollection(this.pool, key);
    for (let i = 0; i < ids.length; i += 200) {
      const chunk = ids.slice(i, i + 200);
      await this.pool.query(
        `DELETE FROM auricity_records WHERE k = ? AND id IN (${chunk.map(() => '?').join(',')})`,
        [key, ...chunk]
      );
    }
  }

  private rowToAccount(r: any): Account {
    return {
      id: r.id, kind: r.kind, login: r.login, passwordHash: r.password_hash,
      refId: r.ref_id, createdAt: Number(r.created_at),
    };
  }

  async getAccount(kind: Account['kind'], login: string) {
    const [rows] = await this.pool.execute('SELECT * FROM auricity_accounts WHERE kind = ? AND login = ?', [kind, login]);
    const r = (rows as any[])[0];
    return r ? this.rowToAccount(r) : undefined;
  }

  async getAccountByRef(kind: Account['kind'], refId: string) {
    const [rows] = await this.pool.execute('SELECT * FROM auricity_accounts WHERE kind = ? AND ref_id = ? LIMIT 1', [kind, refId]);
    const r = (rows as any[])[0];
    return r ? this.rowToAccount(r) : undefined;
  }

  async saveAccount(a: Account) {
    await this.pool.execute(
      `INSERT INTO auricity_accounts (id, kind, login, password_hash, ref_id, created_at) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE login = VALUES(login), password_hash = VALUES(password_hash), ref_id = VALUES(ref_id)`,
      [a.id, a.kind, a.login, a.passwordHash, a.refId ?? null, a.createdAt]
    );
  }

  async deleteAccountByRef(kind: Account['kind'], refId: string) {
    await this.pool.execute('DELETE FROM auricity_accounts WHERE kind = ? AND ref_id = ?', [kind, refId]);
  }

  async putFile(f: FileBlob) {
    await this.pool.execute(
      'INSERT INTO auricity_files (id, mime, name, size, data) VALUES (?, ?, ?, ?, ?)',
      [f.id, f.mime, f.name, f.size, f.data]
    );
  }

  async getFile(id: string) {
    const [rows] = await this.pool.execute('SELECT id, mime, name, size, data FROM auricity_files WHERE id = ?', [id]);
    const r = (rows as any[])[0];
    return r ? { id: r.id, mime: r.mime, name: r.name, size: r.size, data: r.data as Buffer } : undefined;
  }
}

// ---------------------------------------------------------------------------
// JSON files (local development fallback)
// ---------------------------------------------------------------------------
class FileStorage implements Storage {
  readonly kind = 'file' as const;
  constructor(private dir: string) {}

  private p(name: string) { return path.join(this.dir, name); }
  private read<T>(name: string, fallback: T): T {
    try { return JSON.parse(fs.readFileSync(this.p(name), 'utf8')); } catch { return fallback; }
  }
  private write(name: string, value: unknown) {
    const tmp = this.p(`${name}.tmp`);
    fs.writeFileSync(tmp, JSON.stringify(value));
    fs.renameSync(tmp, this.p(name));
  }

  async init() {
    fs.mkdirSync(this.dir, { recursive: true });
    fs.mkdirSync(this.p('files'), { recursive: true });
  }

  async getDoc(key: string) {
    const docs = this.read<Record<string, any>>('_docs.json', {});
    return key in docs ? docs[key] : undefined;
  }
  async setDoc(key: string, value: any) {
    const docs = this.read<Record<string, any>>('_docs.json', {});
    docs[key] = value;
    this.write('_docs.json', docs);
  }

  async clearKey(key: string) {
    const docs = this.read<Record<string, any>>('_docs.json', {});
    if (key in docs) { delete docs[key]; this.write('_docs.json', docs); }
    try { fs.unlinkSync(this.p(`c_${key}.json`)); } catch {}
  }

  private coll(key: string) { return this.read<StoredRecord[] | null>(`c_${key}.json`, null); }
  async listRecords(key: string) {
    return (this.coll(key) || []).slice().sort((a, b) => b.createdAt - a.createdAt);
  }
  async hasCollection(key: string) { return this.coll(key) !== null; }
  async upsertRecords(key: string, records: Array<{ id: string; value: any }>) {
    const list = this.coll(key) || [];
    const byId = new Map(list.map(r => [r.id, r]));
    const now = Date.now();
    for (const r of records) {
      const prev = byId.get(r.id);
      byId.set(r.id, { id: r.id, value: r.value, createdAt: prev ? prev.createdAt : now });
    }
    this.write(`c_${key}.json`, Array.from(byId.values()));
  }
  async insertRecordsIfAbsent(key: string, records: Array<{ id: string; value: any }>) {
    const list = this.coll(key) || [];
    const ids = new Set(list.map(r => r.id));
    const now = Date.now();
    let n = 0;
    for (const r of records) {
      if (ids.has(r.id)) continue;
      list.push({ id: r.id, value: r.value, createdAt: now });
      ids.add(r.id);
      n++;
    }
    this.write(`c_${key}.json`, list);
    return n;
  }
  async deleteRecords(key: string, ids: string[]) {
    const drop = new Set(ids);
    this.write(`c_${key}.json`, (this.coll(key) || []).filter(r => !drop.has(r.id)));
  }

  private accounts() { return this.read<Account[]>('_accounts.json', []); }
  async getAccount(kind: Account['kind'], login: string) {
    return this.accounts().find(a => a.kind === kind && a.login === login);
  }
  async getAccountByRef(kind: Account['kind'], refId: string) {
    return this.accounts().find(a => a.kind === kind && a.refId === refId);
  }
  async saveAccount(a: Account) {
    const list = this.accounts().filter(x => x.id !== a.id && !(x.kind === a.kind && x.login === a.login));
    list.push(a);
    this.write('_accounts.json', list);
  }
  async deleteAccountByRef(kind: Account['kind'], refId: string) {
    this.write('_accounts.json', this.accounts().filter(a => !(a.kind === kind && a.refId === refId)));
  }

  async putFile(f: FileBlob) {
    fs.writeFileSync(this.p(`files/${f.id}.bin`), f.data, { flag: 'wx' });
    fs.writeFileSync(this.p(`files/${f.id}.json`), JSON.stringify({ id: f.id, mime: f.mime, name: f.name, size: f.size }));
  }
  async getFile(id: string) {
    try {
      const meta = JSON.parse(fs.readFileSync(this.p(`files/${id}.json`), 'utf8'));
      return { ...meta, data: fs.readFileSync(this.p(`files/${id}.bin`)) } as FileBlob;
    } catch { return undefined; }
  }
}

export function createStorage(): Storage {
  const env = process.env;
  const common = { connectionLimit: 5, waitForConnections: true, enableKeepAlive: true, charset: 'utf8mb4' };
  if (env.MYSQL_URL) {
    return new MySqlStorage(mysql.createPool({ uri: env.MYSQL_URL, ...common }));
  }
  if (env.MYSQL_HOST && env.MYSQL_USER && env.MYSQL_DATABASE) {
    return new MySqlStorage(mysql.createPool({
      host: env.MYSQL_HOST,
      port: Number(env.MYSQL_PORT || 3306),
      user: env.MYSQL_USER,
      password: env.MYSQL_PASSWORD,
      database: env.MYSQL_DATABASE,
      ...common,
    }));
  }
  const dir = env.AURICITY_DATA_DIR || path.join(process.cwd(), 'data');
  console.warn(`[auricity] MySQL is not configured — using local JSON files in ${dir}. Do NOT use this mode in production.`);
  return new FileStorage(dir);
}
