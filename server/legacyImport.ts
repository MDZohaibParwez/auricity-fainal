// One-time import of data saved by the old file-based server (data/*.json).
// For each auricity_*.json file whose key is not yet in the database, the
// content is copied into MySQL. Existing database data is never overwritten.
import fs from 'fs';
import path from 'path';
import type { Storage } from './storage';
import { getPolicy } from './policy';

export async function importLegacyFiles(storage: Storage) {
  if (storage.kind !== 'mysql') return;
  const dir = process.env.LEGACY_DATA_DIR || path.join(process.cwd(), 'data');
  let files: string[] = [];
  try { files = fs.readdirSync(dir).filter(f => /^auricity_[a-z0-9_]+\.json$/.test(f)); } catch { return; }
  for (const file of files) {
    const key = file.replace(/\.json$/, '');
    const policy = getPolicy(key);
    if (!policy) continue;
    try {
      if ((await storage.hasCollection(key)) || (await storage.getDoc(key)) !== undefined) continue;
      const value = JSON.parse(fs.readFileSync(path.join(dir, file), 'utf8'));
      const isRecords = Array.isArray(value) && value.length > 0 && value.every((x: any) => x && x.id != null);
      if (isRecords) {
        // Passwords from the old system are not imported; those users reset via admin.
        const clean = value.map((v: any) => {
          const c = { ...v };
          delete c.password;
          if (c.personal) { c.personal = { ...c.personal }; delete c.personal.password; }
          return { id: String(v.id), value: c };
        });
        await storage.upsertRecords(key, clean);
      } else {
        const doc = key === 'auricity_settings' && value && typeof value === 'object'
          ? Object.fromEntries(Object.entries(value).filter(([k]) => k !== 'adminPin' && k !== 'superAdminPin'))
          : value;
        await storage.setDoc(key, doc);
      }
      console.log(`[auricity] imported legacy ${file}`);
    } catch (err) {
      console.warn(`[auricity] could not import legacy ${file}:`, (err as Error).message);
    }
  }
}
