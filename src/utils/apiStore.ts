// Talks to the server's /api/store/:key endpoints and holds the login tokens.
//
// The server decides who may read or change what (see server/policy.ts).
// This file only:
//   * attaches the signed-in admin / broker / affiliate / user tokens,
//   * remembers which record ids the browser has seen, so a save can tell the
//     server exactly which records the user deleted (and never wipes records
//     added meanwhile by someone else),
//   * skips saves that would be refused anyway (a visitor's browser never
//     tries to overwrite website content).

export type AuthRole = 'admin' | 'broker' | 'affiliate' | 'user';
const TOKEN_KEY = (role: AuthRole) => `auricity_auth_${role}`;

export function getAuthToken(role: AuthRole): string {
  try { return localStorage.getItem(TOKEN_KEY(role)) || ''; } catch { return ''; }
}

export function setAuthToken(role: AuthRole, token: string | null | undefined) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY(role), token);
    else localStorage.removeItem(TOKEN_KEY(role));
  } catch {}
  window.dispatchEvent(new CustomEvent('auricity-auth-changed', { detail: { role } }));
}

export function isAdminSignedIn() {
  return Boolean(getAuthToken('admin'));
}

/** Headers carrying every token this browser holds. */
export function authHeaders(extra: Record<string, string> = {}): Record<string, string> {
  const tokens = (['admin', 'broker', 'affiliate', 'user'] as AuthRole[]).map(getAuthToken).filter(Boolean);
  return tokens.length ? { ...extra, 'x-auricity-auth': tokens.join(',') } : { ...extra };
}

/** fetch() with auth headers; drops an expired admin token automatically. */
export async function authFetch(url: string, init: RequestInit = {}): Promise<Response> {
  const headers = authHeaders((init.headers as Record<string, string>) || {});
  const res = await fetch(url, { ...init, headers });
  return res;
}

export async function postJson<T = any>(url: string, body: unknown): Promise<{ ok: boolean; status: number; data: T & { error?: string } }> {
  try {
    const res = await authFetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    let data: any = {};
    try { data = await res.json(); } catch {}
    return { ok: res.ok, status: res.status, data };
  } catch {
    return { ok: false, status: 0, data: { error: 'Server se connect nahi ho paya. Internet check karke dobara try karo.' } as any };
  }
}

// Keys whose content only the admin can change. A visitor's browser must
// never try to save these (it would only get "not allowed" back).
const ADMIN_ONLY_KEYS = new Set([
  'auricity_projects', 'auricity_offers', 'auricity_offer_categories', 'auricity_offers_page_config',
  'auricity_realtors', 'auricity_club_cards', 'auricity_cms_pages', 'auricity_home_page_config',
  'auricity_media_library', 'auricity_banner_ads', 'auricity_cms_blogs', 'auricity_training_blogs',
  'auricity_knowledge_hub_config', 'auricity_nav_config', 'auricity_contact_page_config',
  'auricity_custom_services', 'auricity_theme_config', 'auricity_settings',
]);

const knownIds = new Map<string, Set<string>>();
const lastErrors = new Map<string, string>();
/** The server's message for the last failed save of `key` (if any). */
export const lastStoreError = (key: string) => lastErrors.get(key) || '';
const lastSaved = new Map<string, string>();
// Per-record snapshot of what the server already has, so a save only sends
// the records that actually changed (keeps requests small: photos!).
const lastItems = new Map<string, Map<string, string>>();
const isRecordList = (v: unknown): v is any[] =>
  Array.isArray(v) && v.every((x: any) => x && x.id != null && String(x.id) !== '');
function snapshotItems(key: string, value: unknown, merge: boolean) {
  if (!isRecordList(value)) return;
  const m = merge ? lastItems.get(key) || new Map<string, string>() : new Map<string, string>();
  for (const x of value) { try { m.set(String(x.id), JSON.stringify(x)); } catch {} }
  lastItems.set(key, m);
}

const idsOf = (value: unknown): string[] =>
  Array.isArray(value) ? value.map((x: any) => (x && x.id != null ? String(x.id) : '')).filter(Boolean) : [];

function remember(key: string, value: unknown) {
  const set = knownIds.get(key) || new Set<string>();
  for (const id of idsOf(value)) set.add(id);
  knownIds.set(key, set);
  try { lastSaved.set(key, JSON.stringify(value)); } catch {}
  snapshotItems(key, value, false);
}

/** Forget what was loaded (e.g. after login/logout, before reloading). */
export function resetStoreMemory() {
  knownIds.clear();
  lastSaved.clear();
}

export async function fetchStore<T>(key: string): Promise<T | null> {
  const res = await authFetch(`/api/store/${key}`, { cache: 'no-store' });
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`Store request failed (${res.status})`);
  const data = await res.json();
  const value = (data?.value ?? null) as T | null;
  if (value !== null) {
    knownIds.set(key, new Set(idsOf(value)));
    try { lastSaved.set(key, JSON.stringify(value)); } catch {}
    snapshotItems(key, value, false);
  }
  return value;
}

export async function pushStore<T>(key: string, value: T): Promise<boolean> {
  if (ADMIN_ONLY_KEYS.has(key) && !isAdminSignedIn()) return true; // nothing to do for visitors
  let serialized = '';
  try { serialized = JSON.stringify(value); } catch {}
  if (serialized && lastSaved.get(key) === serialized) return true; // unchanged
  let payload: Record<string, unknown> = { value, knownIds: Array.from(knownIds.get(key) || []) };
  const snap = lastItems.get(key);
  if (snap && isRecordList(value)) {
    // Send only new / changed records plus the full id list (so the server
    // can tell deletions apart from records we simply did not resend).
    const changed = value.filter((x: any) => { try { return snap.get(String(x.id)) !== JSON.stringify(x); } catch { return true; } });
    const allIds = value.map((x: any) => String(x.id));
    const ids = new Set(allIds);
    const deleted = Array.from(knownIds.get(key) || []).some(id => !ids.has(id));
    if (!changed.length && !deleted) { try { lastSaved.set(key, serialized); } catch {} return true; }
    payload = { value: changed, allIds, knownIds: Array.from(knownIds.get(key) || []) };
  }
  try {
    const res = await authFetch(`/api/store/${key}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    if (res.status === 403 && isAdminSignedIn()) {
      // Admin session expired — ask them to sign in again.
      window.dispatchEvent(new CustomEvent('auricity-admin-session-expired'));
    }
    if (res.ok) {
      remember(key, value);
      lastErrors.delete(key);
    } else {
      const data = await res.json().catch(() => ({}));
      lastErrors.set(key, String(data?.error || ''));
    }
    return res.ok;
  } catch {
    // Backend unreachable — data is still in this browser and will be sent
    // with the next change.
    return false;
  }
}

export async function deleteFromStore(key: string, id: string): Promise<boolean> {
  try {
    const res = await authFetch(`/api/store/${key}/${encodeURIComponent(id)}`, { method: 'DELETE' });
    if (res.ok) knownIds.get(key)?.delete(id);
    return res.ok;
  } catch {
    return false;
  }
}

export function deletePropertyFromStore(id: string): Promise<boolean> {
  return deleteFromStore('auricity_properties', id);
}
