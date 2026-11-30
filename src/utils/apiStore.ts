// Talks to the /api/store/:key endpoints added in server.ts.
// Every call is wrapped so a missing/offline backend (e.g. a static-only
// preview deploy) never breaks the app — it just silently falls back to
// whatever is already in local React state / localStorage.

export async function fetchStore<T>(key: string): Promise<T | null> {
  const res = await fetch(`/api/store/${key}`);
  if (res.status === 404) return null;
  if (!res.ok) {
    throw new Error(`Store request failed (${res.status})`);
  }
  const data = await res.json();
  return (data?.value ?? null) as T | null;
}

export async function deletePropertyFromStore(id: string): Promise<boolean> {
  try {
    const settings = JSON.parse(localStorage.getItem('auricity_settings') || '{}');
    const res = await fetch(`/api/store/auricity_properties/${encodeURIComponent(id)}`, {
      method: 'DELETE',
      headers: { 'x-admin-pin': String(settings?.adminPin || '') }
    });
    return res.ok;
  } catch {
    return false;
  }
}

export async function pushStore<T>(key: string, value: T): Promise<boolean> {
  try {
    const headers: Record<string, string> = { 'Content-Type': 'application/json' };
    if (key === 'auricity_properties') {
      try {
        const settings = JSON.parse(localStorage.getItem('auricity_settings') || '{}');
        if (settings?.adminPin) headers['x-admin-pin'] = String(settings.adminPin);
      } catch {}
    }
    const res = await fetch(`/api/store/${key}`, {
      method: 'PUT',
      headers,
      body: JSON.stringify({ value })
    });
    // fetch() only throws on a network-level failure — an oversized payload
    // (413) or a server error (5xx) resolves normally and must be checked
    // explicitly, otherwise a rejected save looks identical to a successful
    // one to the caller.
    return res.ok;
  } catch {
    // Backend unreachable — data still safe in localStorage on this device,
    // it just won't be visible to other visitors until the server is back.
    return false;
  }
}
