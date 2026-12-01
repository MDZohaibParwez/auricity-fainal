// /api/store/*, /api/auth/*, contact messages and broker documents.
import crypto from 'crypto';
import express from 'express';
import type { Storage } from './storage';
import { getPolicy, VALID_KEY, PRIVATE_SETTING_FIELDS, sanitizeItem, isSignedIn, submittedBy, type KeyPolicy } from './policy';
import {
  getPrincipal, clientIp, createLimiter, hashPassword, verifyPassword, signToken,
  normaliseLogin, verifyToken, type Principal,
} from './auth';

const json = (v: unknown) => JSON.stringify(v);
const idOf = (v: any) => (v && (typeof v.id === 'string' || typeof v.id === 'number') ? String(v.id) : '');
const isRecordArray = (v: unknown): v is any[] => Array.isArray(v) && v.every(x => idOf(x) !== '');
const cleanText = (v: unknown, max: number) =>
  String(v ?? '').trim().replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '').slice(0, max);

// ---------------------------------------------------------------------------
// Account helpers (brokers, affiliates, website users)
// ---------------------------------------------------------------------------
type AccountKind = 'broker' | 'affiliate' | 'user';
const ACCOUNT_KEYS: Record<AccountKind, string> = {
  broker: 'auricity_broker_applications_v1',
  affiliate: 'auricity_affiliate_applications_v1',
  user: 'auricity_account_registry',
};
const kindForKey = (key: string) =>
  (Object.entries(ACCOUNT_KEYS).find(([, k]) => k === key)?.[0] as AccountKind | undefined);

/** All the login identifiers (mobile + email) of a profile record, whatever its shape. */
function loginsOf(v: any): string[] {
  const candidates = [
    v?.personal?.mobile, v?.personal?.email, v?.basic?.mobile, v?.basic?.email,
    v?.mobile, v?.email, v?.phone,
  ];
  return Array.from(new Set(candidates.map(normaliseLogin).filter(x => x && x.length >= 5)));
}

const PASSWORD_FIELDS = ['password', 'confirmPassword', 'passwordHash'];
function stripSecrets(v: any): any {
  if (!v || typeof v !== 'object') return v;
  const copy: any = { ...v };
  for (const f of PASSWORD_FIELDS) delete copy[f];
  if (copy.personal && typeof copy.personal === 'object') {
    copy.personal = { ...copy.personal };
    for (const f of PASSWORD_FIELDS) delete copy.personal[f];
  }
  if (copy.basic && typeof copy.basic === 'object') {
    copy.basic = { ...copy.basic };
    for (const f of PASSWORD_FIELDS) delete copy.basic[f];
  }
  return copy;
}
function passwordIn(v: any): string {
  const p = v?.password ?? v?.personal?.password ?? v?.basic?.password;
  return typeof p === 'string' ? p : '';
}

async function setAccountPassword(storage: Storage, kind: AccountKind, record: any, password: string) {
  const hash = hashPassword(password);
  const refId = idOf(record);
  for (const login of loginsOf(record)) {
    const existing = await storage.getAccount(kind, login);
    if (existing && existing.refId !== refId) continue; // login owned by someone else
    await storage.saveAccount({
      id: existing?.id || `acc-${crypto.randomBytes(8).toString('hex')}`,
      kind, login, passwordHash: hash, refId, createdAt: existing?.createdAt || Date.now(),
    });
  }
}

/** Strong-password rule for broker / affiliate / owner accounts. */
export function passwordProblem(pw: string): string | null {
  if (pw.length < 8) return 'Password kam se kam 8 characters ka hona chahiye.';
  if (!/[A-Za-z]/.test(pw) || !/[0-9]/.test(pw)) return 'Password mein kam se kam ek letter aur ek number hona chahiye.';
  if (/^(password|12345678|qwerty)/i.test(pw)) return 'Ye password bahut common hai, koi aur chuniye.';
  return null;
}

/** Fields an account owner may never change on their own profile. */
const PROTECTED_PROFILE_FIELDS = ['id', 'status', 'reviewedAt', 'reviewerNotes', 'adminNotes', 'applicationId', 'affiliateId', 'referralCode', 'rating', 'dealsClosed', 'rewards', 'clicks', 'referrals'];

export function registerStoreRoutes(app: express.Express, storage: Storage) {
  const keyLimiters = new Map<string, ReturnType<typeof createLimiter>>();
  const limiterFor = (key: string, perHour: number) => {
    let l = keyLimiters.get(key);
    if (!l) { l = createLimiter(perHour, 3600_000); keyLimiters.set(key, l); }
    return l;
  };
  const loginLimiter = createLimiter(8, 15 * 60_000);

  const requireAdmin: express.RequestHandler = (req, res, next) => {
    if (!getPrincipal(req).admin) return res.status(403).json({ error: 'Admin login required' });
    next();
  };

  // -------------------------------------------------------------------------
  // Generic read
  // -------------------------------------------------------------------------
  async function readFor(key: string, policy: KeyPolicy, p: Principal) {
    const isColl = await storage.hasCollection(key);
    if (!isColl) {
      const doc = await storage.getDoc(key);
      if (doc === undefined) return policy.kind === 'content' ? undefined : [];
      if (p.admin) {
        if (key === 'auricity_settings') return policy.publicView ? policy.publicView(doc) : doc;
        return doc;
      }
      if (policy.kind !== 'content') return Array.isArray(doc) ? [] : null;
      return policy.publicView ? policy.publicView(doc) : doc;
    }
    const records = await storage.listRecords(key);
    let values = records.map(r => r.value);
    if (policy.kind === 'accounts') values = values.map(stripSecrets);
    if (p.admin) return values;
    if (policy.kind === 'content') {
      if (policy.publicFilter) values = values.filter(v => policy.publicFilter!(v, p));
    } else {
      // Brokers/affiliates see records assigned to them; signed-in owners
      // see what they submitted themselves.
      values = values.filter(v => policy.ownerOf?.(v, p) || submittedBy(v, p));
    }
    if (policy.kind === 'accounts') {
      const kind = kindForKey(key);
      const mine = kind === 'broker' ? p.brokerId : kind === 'affiliate' ? p.affiliateId : p.userId;
      values = mine ? records.map(r => stripSecrets(r.value)).filter(v => idOf(v) === mine) : [];
    }
    return policy.publicView ? values.map(policy.publicView) : values;
  }

  app.get('/api/store/:key', async (req, res) => {
    const { key } = req.params;
    const policy = getPolicy(key);
    if (!VALID_KEY.test(key) || !policy) return res.status(404).json({ error: 'Not found' });
    try {
      const value = await readFor(key, policy, getPrincipal(req));
      res.setHeader('Cache-Control', 'no-store');
      // Nothing saved yet -> value: null (the site then uses its built-in defaults).
      return res.json({ key, value: value === undefined ? null : value });
    } catch (err) {
      console.error(`[store] read ${key} failed`, err);
      return res.status(500).json({ error: 'Failed to read data' });
    }
  });

  // -------------------------------------------------------------------------
  // Generic write.
  // Body: { value, knownIds?: string[] }
  //   * value     – the full list (or document) as the browser currently has it
  //   * knownIds  – ids the browser had previously loaded/saved. Records that
  //                 are in knownIds but missing from value were deleted by the
  //                 user. Records the browser never knew about (e.g. a lead
  //                 that arrived a second ago) are never deleted.
  // -------------------------------------------------------------------------
  app.put('/api/store/:key', async (req, res) => {
    const { key } = req.params;
    const policy = getPolicy(key);
    if (!VALID_KEY.test(key) || !policy) return res.status(404).json({ error: 'Not found' });
    const body = req.body || {};
    if (body.value === undefined) return res.status(400).json({ error: 'Request body must be { "value": ... }' });
    const p = getPrincipal(req);
    const value = body.value;
    const accountKind = kindForKey(key);

    try {
      // Documents (single JSON value): admin only.
      const isColl = await storage.hasCollection(key);
      const treatAsCollection = isRecordArray(value) &&
        (value.length > 0 || isColl || policy.kind !== 'content' || key === 'auricity_properties');
      if (!treatAsCollection) {
        if (isColl) return res.status(400).json({ error: 'Every item needs an id' });
        if (!p.admin) return res.status(403).json({ error: 'Admin login required' });
        let doc = value;
        if (key === 'auricity_settings' && doc && typeof doc === 'object') {
          doc = { ...doc };
          for (const f of PRIVATE_SETTING_FIELDS) delete doc[f];
        }
        await storage.setDoc(key, doc);
        return res.json({ ok: true });
      }

      const incoming = (value as any[]).slice(0, 5000);
      const existingList = await storage.listRecords(key);
      const existing = new Map(existingList.map(r => [r.id, r.value]));
      const knownIds: string[] = Array.isArray(body.knownIds) ? body.knownIds.map(String).slice(0, 10000) : [];
      const incomingIds = new Set(incoming.map(idOf));

      const upserts: Array<{ id: string; value: any }> = [];
      const inserts: Array<{ id: string; value: any }> = [];
      let rejected = 0;
      const reasons: string[] = [];

      for (const item of incoming) {
        const id = idOf(item);
        const prev = existing.get(id);
        if (prev !== undefined) {
          if (p.admin) {
            let next = item;
            if (accountKind) {
              const pw = passwordIn(item);
              if (pw && pw.length >= 6) await setAccountPassword(storage, accountKind, item, pw);
              next = stripSecrets(item);
            }
            if (json(next) !== json(prev)) upserts.push({ id, value: next });
          } else if (policy.ownerOf?.(prev, p) || (accountKind && isOwnProfile(accountKind, id, p))) {
            const clean = sanitizeItem(policy, item);
            if (!clean) { rejected++; continue; }
            let next = policy.prepareOwnerUpdate ? policy.prepareOwnerUpdate(prev, clean, p) : clean;
            if (accountKind) {
              next = stripSecrets(next);
              for (const f of PROTECTED_PROFILE_FIELDS) if (f in prev) next[f] = prev[f];
            }
            if (json(next) !== json(prev)) upserts.push({ id, value: next });
          }
          continue;
        }
        // New record
        if (p.admin) {
          let next = item;
          if (accountKind) {
            const pw = passwordIn(item);
            if (pw && pw.length >= 6) await setAccountPassword(storage, accountKind, item, pw);
            next = stripSecrets(item);
          }
          upserts.push({ id, value: next });
          continue;
        }
        if (accountKind) { rejected++; continue; } // use /api/auth/:kind/register
        const allowed = policy.canInsert ? policy.canInsert(p) : policy.kind === 'inbox';
        if (!allowed) { rejected++; continue; }
        if (policy.requiresLogin && !isSignedIn(p)) {
          const settings = policy.requiresLogin === 'setting' ? await getSettings() : null;
          if (policy.requiresLogin === 'always' || settings?.requireLoginForEnquiries !== false) {
            reasons.push('Pehle login karein — Sign In / Register karke dobara try karein.');
            rejected++;
            continue;
          }
        }
        if (policy.beforeInsert) {
          const refusal = policy.beforeInsert(item, existingList.map(r => r.value).concat(inserts.map(i => i.value)), p, await getSettings());
          if (refusal) { reasons.push(refusal); rejected++; continue; }
        }
        const size = Buffer.byteLength(json(item));
        if (size > (policy.maxItemBytes ?? 256 * 1024)) { rejected++; continue; }
        const clean = sanitizeItem(policy, item);
        if (!clean) { rejected++; continue; }
        if (!limiterFor(key, policy.insertPerHour ?? 20).hit(clientIp(req))) {
          return res.status(429).json({ error: 'Too many submissions. Please try again later.' });
        }
        const prepared = policy.prepareInsert ? policy.prepareInsert(clean, p) : clean;
        // Remember who submitted it so it shows up in their account.
        if (p.userId) prepared.submittedByUserId = p.userId;
        inserts.push({ id, value: prepared });
      }

      // Deletions: only ids the browser knew about and has now removed.
      const deletions: string[] = [];
      for (const id of knownIds) {
        if (incomingIds.has(id) || !existing.has(id)) continue;
        const prev = existing.get(id);
        if (p.admin || policy.ownerOf?.(prev, p)) deletions.push(id);
      }

      if (upserts.length) await storage.upsertRecords(key, upserts);
      if (inserts.length) await storage.insertRecordsIfAbsent(key, inserts);
      if (deletions.length) {
        await storage.deleteRecords(key, deletions);
        if (accountKind) for (const id of deletions) await storage.deleteAccountByRef(accountKind, id);
      }
      if (!upserts.length && !inserts.length && !deletions.length && rejected && !p.admin) {
        return res.status(403).json({ error: reasons[0] || 'Not allowed', reasons });
      }
      // Make sure an empty-but-existing collection is remembered as a collection.
      if (!existingList.length && !upserts.length && !inserts.length && p.admin) await storage.upsertRecords(key, []);
      return res.json({ ok: true, saved: upserts.length + inserts.length, deleted: deletions.length });
    } catch (err) {
      console.error(`[store] write ${key} failed`, err);
      return res.status(500).json({ error: 'Failed to save data' });
    }
  });

  async function getSettings() {
    try { return (await storage.getDoc('auricity_settings')) || {}; } catch { return {}; }
  }

  function isOwnProfile(kind: AccountKind, id: string, p: Principal) {
    return (kind === 'broker' && p.brokerId === id) || (kind === 'affiliate' && p.affiliateId === id) || (kind === 'user' && p.userId === id);
  }

  app.delete('/api/store/:key/:id', async (req, res) => {
    const { key, id } = req.params;
    const policy = getPolicy(key);
    if (!VALID_KEY.test(key) || !policy) return res.status(404).json({ error: 'Not found' });
    const p = getPrincipal(req);
    try {
      const prev = (await storage.listRecords(key)).find(r => r.id === id);
      if (!prev) return res.status(404).json({ error: 'Not found' });
      if (!p.admin && !policy.ownerOf?.(prev.value, p)) return res.status(403).json({ error: 'Not allowed' });
      await storage.deleteRecords(key, [id]);
      const accountKind = kindForKey(key);
      if (accountKind) await storage.deleteAccountByRef(accountKind, id);
      return res.json({ ok: true, id });
    } catch (err) {
      console.error(`[store] delete ${key}/${id} failed`, err);
      return res.status(500).json({ error: 'Failed to delete' });
    }
  });

  // -------------------------------------------------------------------------
  // Admin login (PIN). The PIN lives in the DB as a hash; on first start it is
  // taken from the AURICITY_ADMIN_PIN environment variable.
  // -------------------------------------------------------------------------
  async function adminAccount() {
    const acc = await storage.getAccount('admin', 'admin');
    if (acc) return acc;
    const envPin = String(process.env.AURICITY_ADMIN_PIN || '').trim();
    if (!envPin) return undefined;
    const created = { id: 'acc-admin', kind: 'admin' as const, login: 'admin', passwordHash: hashPassword(envPin), refId: null, createdAt: Date.now() };
    await storage.saveAccount(created);
    return created;
  }

  app.post('/api/auth/admin/login', async (req, res) => {
    const ip = clientIp(req);
    if (!loginLimiter.hit(`admin:${ip}`)) return res.status(429).json({ error: 'Too many attempts. Wait 15 minutes and try again.' });
    try {
      const acc = await adminAccount();
      if (!acc) return res.status(503).json({ error: 'Admin PIN is not set on the server (AURICITY_ADMIN_PIN).' });
      const pin = String(req.body?.pin || '').trim();
      if (!pin || !verifyPassword(pin, acc.passwordHash)) return res.status(401).json({ error: 'Invalid PIN' });
      loginLimiter.reset(`admin:${ip}`);
      return res.json({ token: signToken('admin', 'admin', 12) });
    } catch (err) {
      console.error('[auth] admin login failed', err);
      return res.status(500).json({ error: 'Login failed' });
    }
  });

  app.post('/api/auth/admin/change-pin', requireAdmin, async (req, res) => {
    const current = String(req.body?.currentPin || '').trim();
    const next = String(req.body?.newPin || '').trim();
    if (next.length < 6) return res.status(400).json({ error: 'New PIN must be at least 6 characters.' });
    const acc = await adminAccount();
    if (!acc || !verifyPassword(current, acc.passwordHash)) return res.status(401).json({ error: 'Current PIN is wrong.' });
    await storage.saveAccount({ ...acc, passwordHash: hashPassword(next) });
    return res.json({ ok: true });
  });

  app.get('/api/auth/admin/check', (req, res) => res.json({ admin: getPrincipal(req).admin }));

  // -------------------------------------------------------------------------
  // Broker / affiliate / website-user register + login
  // -------------------------------------------------------------------------
  app.post('/api/auth/:kind/register', async (req, res) => {
    const kind = req.params.kind as AccountKind;
    const key = ACCOUNT_KEYS[kind];
    if (!key) return res.status(404).json({ error: 'Not found' });
    const policy = getPolicy(key)!;
    const record = req.body?.record;
    const password = String(req.body?.password || passwordIn(record) || '');
    if (!record || typeof record !== 'object' || !idOf(record)) return res.status(400).json({ error: 'Invalid registration' });
    const weak = passwordProblem(password);
    if (weak) return res.status(400).json({ error: weak });
    if (Buffer.byteLength(json(record)) > (policy.maxItemBytes ?? 1024 * 1024)) return res.status(413).json({ error: 'Registration is too large (photos?)' });
    if (!limiterFor(`register:${kind}`, policy.insertPerHour ?? 5).hit(clientIp(req))) {
      return res.status(429).json({ error: 'Too many registrations from this network. Try again later.' });
    }
    try {
      const logins = loginsOf(record);
      if (!logins.length) return res.status(400).json({ error: 'Mobile number or email is required.' });
      for (const login of logins) {
        if (await storage.getAccount(kind, login)) return res.status(409).json({ error: 'An account with this mobile/email already exists. Please sign in.' });
      }
      const clean = stripSecrets(record);
      if ('status' in clean || kind !== 'user') clean.status = kind === 'user' ? clean.status : 'under_review';
      delete clean.reviewedAt; delete clean.reviewerNotes; delete clean.adminNotes;
      const inserted = await storage.insertRecordsIfAbsent(key, [{ id: idOf(clean), value: clean }]);
      if (!inserted) return res.status(409).json({ error: 'Application already exists.' });
      await setAccountPassword(storage, kind, clean, password);
      const token = kind === 'user' ? signToken('user', idOf(clean), 24 * 30) : undefined;
      return res.status(201).json({ ok: true, record: clean, token });
    } catch (err) {
      console.error(`[auth] ${kind} register failed`, err);
      return res.status(500).json({ error: 'Registration failed' });
    }
  });

  app.post('/api/auth/:kind/login', async (req, res) => {
    const kind = req.params.kind as AccountKind;
    const key = ACCOUNT_KEYS[kind];
    if (!key) return res.status(404).json({ error: 'Not found' });
    const ip = clientIp(req);
    if (!loginLimiter.hit(`${kind}:${ip}`)) return res.status(429).json({ error: 'Too many attempts. Wait 15 minutes and try again.' });
    try {
      const login = normaliseLogin(req.body?.login);
      const password = String(req.body?.password || '');
      const acc = login ? await storage.getAccount(kind, login) : undefined;
      if (!acc || !verifyPassword(password, acc.passwordHash)) {
        return res.status(401).json({ error: 'Incorrect mobile/email or password.' });
      }
      const rec = (await storage.listRecords(key)).find(r => r.id === acc.refId);
      if (!rec) return res.status(404).json({ error: 'Account profile not found. Contact support.' });
      loginLimiter.reset(`${kind}:${ip}`);
      const record = stripSecrets(rec.value);
      const status = String(record.status || 'approved');
      // Only approved brokers / affiliates get a working session token.
      const approved = kind === 'user' || status === 'approved';
      return res.json({
        ok: true,
        record,
        approved,
        token: approved ? signToken(kind, rec.id, kind === 'user' ? 24 * 30 : 24, kind === 'affiliate' ? String(record.affiliateId || '') : undefined) : undefined,
      });
    } catch (err) {
      console.error(`[auth] ${kind} login failed`, err);
      return res.status(500).json({ error: 'Login failed' });
    }
  });

  app.post('/api/auth/:kind/change-password', async (req, res) => {
    const kind = req.params.kind as AccountKind;
    const key = ACCOUNT_KEYS[kind];
    if (!key) return res.status(404).json({ error: 'Not found' });
    const p = getPrincipal(req);
    const id = String(req.body?.id || '');
    const next = String(req.body?.newPassword || '');
    const weak = passwordProblem(next);
    if (weak) return res.status(400).json({ error: weak });
    const rec = (await storage.listRecords(key)).find(r => r.id === id);
    if (!rec) return res.status(404).json({ error: 'Account not found' });
    if (!p.admin) {
      if (!isOwnProfile(kind, id, p)) return res.status(403).json({ error: 'Not allowed' });
      const acc = await storage.getAccountByRef(kind, id);
      if (!acc || !verifyPassword(String(req.body?.currentPassword || ''), acc.passwordHash)) {
        return res.status(401).json({ error: 'Current password is wrong.' });
      }
    }
    await setAccountPassword(storage, kind, rec.value, next);
    return res.json({ ok: true });
  });

  // -------------------------------------------------------------------------
  // Contact messages
  // -------------------------------------------------------------------------
  const contactLimiter = createLimiter(5, 10 * 60_000);
  const CONTACT_KEY = 'auricity_contact_messages';
  const validEmail = (v: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);

  app.post('/api/contact/messages', async (req, res) => {
    if (!contactLimiter.hit(clientIp(req))) return res.status(429).json({ error: 'Too many messages. Please try again later.' });
    const body = req.body || {};
    if (String(body.website || '').trim()) return res.status(400).json({ error: 'Invalid submission' });
    const name = cleanText(body.name, 120), email = cleanText(body.email, 160), phone = cleanText(body.phone, 40);
    const subject = cleanText(body.subject, 180), inquiryType = cleanText(body.inquiryType, 80), message = cleanText(body.message, 5000);
    if (!name || !validEmail(email) || !subject || !message || message.length < 10 || !inquiryType) {
      return res.status(400).json({ error: 'Please provide valid required fields.' });
    }
    const createdAt = new Date().toISOString();
    const record = { id: `contact-${Date.now()}-${crypto.randomBytes(4).toString('hex')}`, name, email, phone: phone || undefined, subject, inquiryType, message, status: 'new', createdAt, updatedAt: createdAt };
    try {
      await storage.insertRecordsIfAbsent(CONTACT_KEY, [{ id: record.id, value: record }]);
      return res.status(201).json({ ok: true, id: record.id });
    } catch (err) {
      console.error('Contact message error:', err);
      return res.status(500).json({ error: 'Unable to submit message' });
    }
  });

  app.get('/api/contact/messages', requireAdmin, async (_req, res) => {
    res.json({ value: (await storage.listRecords(CONTACT_KEY)).map(r => r.value) });
  });

  app.patch('/api/contact/messages/:id', requireAdmin, async (req, res) => {
    const rec = (await storage.listRecords(CONTACT_KEY)).find(r => r.id === req.params.id);
    if (!rec) return res.status(404).json({ error: 'Message not found' });
    const allowed = new Set(['new', 'read', 'in_progress', 'resolved', 'archived']);
    const patch = req.body || {};
    const next = {
      ...rec.value,
      status: allowed.has(patch.status) ? patch.status : rec.value.status,
      adminNotes: patch.adminNotes !== undefined ? cleanText(patch.adminNotes, 2000) : rec.value.adminNotes,
      updatedAt: new Date().toISOString(),
    };
    await storage.upsertRecords(CONTACT_KEY, [{ id: rec.id, value: next }]);
    res.json({ value: next });
  });

  app.delete('/api/contact/messages/:id', requireAdmin, async (req, res) => {
    await storage.deleteRecords(CONTACT_KEY, [req.params.id]);
    res.json({ ok: true });
  });

  // -------------------------------------------------------------------------
  // Broker verification documents (private: admin only)
  // -------------------------------------------------------------------------
  const DOC_TYPES = new Set(['application/pdf', 'image/jpeg', 'image/png']);
  const docLimiter = createLimiter(15, 3600_000);

  app.post('/api/broker/documents', async (req, res) => {
    if (!docLimiter.hit(clientIp(req))) return res.status(429).json({ error: 'Too many uploads. Try again later.' });
    try {
      const { data, name, type } = req.body || {};
      if (!data || !name || !DOC_TYPES.has(type)) return res.status(400).json({ error: 'Valid PDF, JPG or PNG document is required' });
      const bytes = Buffer.from(String(data), 'base64');
      if (!bytes.length || bytes.length > 5 * 1024 * 1024) return res.status(400).json({ error: 'Document must be 5 MB or smaller' });
      const cleanName = String(name).split(/[\\/]/).pop()!.replace(/[^a-zA-Z0-9._-]/g, '_').slice(0, 200);
      const storageKey = crypto.randomBytes(24).toString('hex');
      await storage.putFile({ id: storageKey, mime: type, name: cleanName, size: bytes.length, data: bytes });
      return res.json({ storageKey, name: cleanName, type, size: bytes.length });
    } catch (err) {
      console.error('Broker document upload error:', err);
      return res.status(500).json({ error: 'Failed to store verification document' });
    }
  });

  app.get('/api/broker/documents/:storageKey', async (req, res) => {
    // Admin token may arrive as a header or (for links opened in a new tab) as ?auth=
    const queryToken = typeof req.query.auth === 'string' ? verifyToken(req.query.auth) : null;
    if (!getPrincipal(req).admin && queryToken?.role !== 'admin') {
      return res.status(403).json({ error: 'Admin authorization required' });
    }
    const key = String(req.params.storageKey || '');
    if (!/^[a-f0-9]{48}$/.test(key)) return res.status(400).json({ error: 'Invalid document key' });
    const file = await storage.getFile(key);
    if (!file) return res.status(404).json({ error: 'Document not found' });
    res.setHeader('Content-Type', file.mime);
    res.setHeader('Content-Disposition', `inline; filename="${file.name}"`);
    res.setHeader('Cache-Control', 'private, no-store');
    res.send(file.data);
  });

  // -------------------------------------------------------------------------
  // Restore (admin): replaces each key present in the backup file.
  // Accepts the new format { data: { auricity_x: value } } and the older
  // export format ({ allProperties, projects, ... }).
  // -------------------------------------------------------------------------
  const LEGACY_BACKUP_NAMES: Record<string, string> = {
    allProperties: 'auricity_properties', projects: 'auricity_projects', offers: 'auricity_offers',
    homePageConfig: 'auricity_home_page_config', cmsPages: 'auricity_cms_pages', navigationConfig: 'auricity_nav_config',
    settings: 'auricity_settings', realtors: 'auricity_realtors', clubCardsConfig: 'auricity_club_cards',
    bannerAds: 'auricity_banner_ads', cmsBlogs: 'auricity_cms_blogs', trainingBlogs: 'auricity_training_blogs',
    knowledgeHubConfig: 'auricity_knowledge_hub_config', leads: 'auricity_leads', serviceBookings: 'auricity_bookings',
    contactPageConfig: 'auricity_contact_page_config', contactMessages: 'auricity_contact_messages',
  };

  app.post('/api/admin/restore', requireAdmin, async (req, res) => {
    const body = req.body || {};
    const source: Record<string, unknown> = body.data && typeof body.data === 'object' ? body.data : {};
    if (!body.data) for (const [name, key] of Object.entries(LEGACY_BACKUP_NAMES)) if (body[name] !== undefined) source[key] = body[name];
    const restored: string[] = [];
    try {
      for (const [key, value] of Object.entries(source)) {
        if (!getPolicy(key) || value === undefined || value === null) continue;
        await storage.clearKey(key);
        if (isRecordArray(value) && (value.length > 0 || getPolicy(key)!.kind !== 'content')) {
          await storage.upsertRecords(key, (value as any[]).map(v => ({ id: idOf(v), value: kindForKey(key) ? stripSecrets(v) : v })));
        } else {
          let doc: any = value;
          if (key === 'auricity_settings' && doc && typeof doc === 'object') {
            doc = { ...doc };
            for (const f of PRIVATE_SETTING_FIELDS) delete doc[f];
          }
          await storage.setDoc(key, doc);
        }
        restored.push(key);
      }
      return res.json({ ok: true, restored });
    } catch (err) {
      console.error('[admin] restore failed', err);
      return res.status(500).json({ error: 'Restore failed part-way. Please try again.', restored });
    }
  });

  // Reset website content (design, pages, menus, banners...) to the built-in
  // defaults. Properties, leads, bookings, messages and accounts are kept.
  app.post('/api/admin/reset-content', requireAdmin, async (_req, res) => {
    const { POLICIES } = await import('./policy');
    const keys = Object.keys(POLICIES).filter(k => POLICIES[k].kind === 'content' && k !== 'auricity_properties' && k !== 'auricity_settings');
    for (const key of keys) await storage.clearKey(key);
    res.json({ ok: true, cleared: keys });
  });

  // -------------------------------------------------------------------------
  // Full backup (admin) – every key in one JSON download.
  // -------------------------------------------------------------------------
  app.get('/api/admin/backup', requireAdmin, async (_req, res) => {
    const { POLICIES } = await import('./policy');
    const out: Record<string, unknown> = {};
    for (const key of Object.keys(POLICIES)) {
      out[key] = await readFor(key, POLICIES[key], { admin: true });
    }
    res.setHeader('Content-Disposition', `attachment; filename="auricity-backup-${new Date().toISOString().slice(0, 10)}.json"`);
    res.json({ exportedAt: new Date().toISOString(), data: out });
  });
}
