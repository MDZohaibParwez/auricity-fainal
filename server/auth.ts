// Password hashing, signed session tokens and simple rate limiting.
// Uses only Node's built-in crypto (no extra packages needed on the host).
import crypto from 'crypto';
import type express from 'express';
import type { Storage } from './storage';

export type Role = 'admin' | 'broker' | 'affiliate' | 'user';

export interface Principal {
  admin: boolean;
  brokerId?: string;
  affiliateId?: string;
  /** The affiliate's public code (AUR-AF-...) that referrals are tagged with. */
  affiliateCode?: string;
  userId?: string;
}

const SCRYPT_N = 16384;

export function hashPassword(password: string): string {
  const salt = crypto.randomBytes(16);
  const hash = crypto.scryptSync(password, salt, 64, { N: SCRYPT_N });
  return `scrypt$${SCRYPT_N}$${salt.toString('base64')}$${hash.toString('base64')}`;
}

export function verifyPassword(password: string, stored: string): boolean {
  try {
    const [algo, n, saltB64, hashB64] = String(stored).split('$');
    if (algo !== 'scrypt') return false;
    const expected = Buffer.from(hashB64, 'base64');
    const actual = crypto.scryptSync(password, Buffer.from(saltB64, 'base64'), expected.length, { N: Number(n) });
    return crypto.timingSafeEqual(expected, actual);
  } catch {
    return false;
  }
}

let secret: Buffer | null = null;

/** Loads the token signing secret from env, or creates one and keeps it in the DB. */
export async function initAuthSecret(storage: Storage) {
  if (process.env.AUTH_SECRET && process.env.AUTH_SECRET.length >= 16) {
    secret = Buffer.from(process.env.AUTH_SECRET);
    return;
  }
  let stored = await storage.getDoc('_server_auth_secret');
  if (typeof stored !== 'string' || stored.length < 32) {
    stored = crypto.randomBytes(48).toString('base64');
    await storage.setDoc('_server_auth_secret', stored);
  }
  secret = Buffer.from(stored);
}

const b64url = (b: Buffer | string) => Buffer.from(b).toString('base64url');

export function signToken(role: Role, sub: string, ttlHours = 12, extra?: string): string {
  if (!secret) throw new Error('auth secret not initialised');
  const payload = b64url(JSON.stringify({ r: role, s: sub, e: Date.now() + ttlHours * 3600_000, ...(extra ? { x: extra } : {}) }));
  const sig = crypto.createHmac('sha256', secret).update(payload).digest('base64url');
  return `${payload}.${sig}`;
}

export function verifyToken(token: string): { role: Role; sub: string; extra?: string } | null {
  if (!secret || !token) return null;
  const [payload, sig] = token.split('.');
  if (!payload || !sig) return null;
  const expected = crypto.createHmac('sha256', secret).update(payload).digest('base64url');
  const a = Buffer.from(sig);
  const b = Buffer.from(expected);
  if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) return null;
  try {
    const data = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8'));
    if (typeof data.e !== 'number' || data.e < Date.now()) return null;
    return { role: data.r, sub: String(data.s), extra: data.x ? String(data.x) : undefined };
  } catch {
    return null;
  }
}

/** Reads every token the browser sent (admin + broker + affiliate may coexist). */
export function getPrincipal(req: express.Request): Principal {
  const principal: Principal = { admin: false };
  const raw = String(req.header('x-auricity-auth') || '');
  for (const t of raw.split(',').map(s => s.trim()).filter(Boolean).slice(0, 4)) {
    const v = verifyToken(t);
    if (!v) continue;
    if (v.role === 'admin') principal.admin = true;
    if (v.role === 'broker') principal.brokerId = v.sub;
    if (v.role === 'affiliate') { principal.affiliateId = v.sub; principal.affiliateCode = v.extra; }
    if (v.role === 'user') principal.userId = v.sub;
  }
  return principal;
}

/** Visitor IP as seen by the hosting proxy (express 'trust proxy' = 1 hop). */
export function clientIp(req: express.Request): string {
  return String(req.ip || req.socket?.remoteAddress || 'unknown');
}

/** Fixed-window in-memory rate limiter. */
export function createLimiter(max: number, windowMs: number) {
  const hits = new Map<string, { count: number; resetAt: number }>();
  return {
    hit(id: string): boolean {
      const now = Date.now();
      if (hits.size > 5000) for (const [k, v] of hits) if (v.resetAt < now) hits.delete(k);
      const b = hits.get(id);
      if (!b || b.resetAt < now) {
        hits.set(id, { count: 1, resetAt: now + windowMs });
        return true;
      }
      b.count++;
      return b.count <= max;
    },
    reset(id: string) { hits.delete(id); },
  };
}

export const normaliseLogin = (v: unknown) => {
  const s = String(v ?? '').trim().toLowerCase();
  if (s.includes('@')) return s;
  const digits = s.replace(/[^0-9]/g, '');
  return digits.length > 10 ? digits.slice(-10) : digits;
};
