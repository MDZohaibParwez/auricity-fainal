/**
 * Small helpers for project / property detail pages.
 */

/** True when a spec value is worth showing (not empty, not 0). */
export const hasValue = (v: unknown): boolean => {
  if (v === null || v === undefined) return false;
  if (typeof v === 'number') return Number.isFinite(v) && v > 0;
  if (Array.isArray(v)) return v.filter(Boolean).length > 0;
  return String(v).trim().length > 0;
};

/**
 * Reads latitude/longitude out of a Google Maps link the admin pasted, e.g.
 *   https://www.google.com/maps/place/.../@19.8762,75.3433,17z
 *   https://maps.google.com/?q=19.8762,75.3433
 *   https://www.google.com/maps/search/?api=1&query=19.8762,75.3433
 * Short links (maps.app.goo.gl) carry no coordinates, so they return null and
 * the page falls back to the written address.
 */
export const coordsFromMapLink = (link?: string): { lat: number; lng: number } | null => {
  if (!link) return null;
  let text = String(link).trim();
  try { text = decodeURIComponent(text); } catch { /* keep as typed */ }
  // Plain "19.8762, 75.3433" typed by the admin
  const plain = /^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/.exec(text);
  if (plain) {
    const lat = Number(plain[1]);
    const lng = Number(plain[2]);
    if (Math.abs(lat) <= 90 && Math.abs(lng) <= 180) return { lat, lng };
  }
  const patterns = [
    /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/, // exact pin inside place links
    /@(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/,
    /[?&](?:q|query|ll|destination|center)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/,
  ];
  for (const re of patterns) {
    const m = re.exec(text);
    if (m) {
      const lat = Number(m[1]);
      const lng = Number(m[2]);
      if (Math.abs(lat) <= 90 && Math.abs(lng) <= 180) return { lat, lng };
    }
  }
  return null;
};

/** Only allow a real http(s) Google Maps link to be used as the "Get Directions" target. */
export const safeMapLink = (link?: string): string | undefined => {
  if (!link) return undefined;
  try {
    const u = new URL(String(link).trim());
    if (u.protocol !== 'https:' && u.protocol !== 'http:') return undefined;
    const host = u.hostname.toLowerCase();
    const ok = host === 'goo.gl' || host === 'maps.app.goo.gl' || host.endsWith('.google.com') || host === 'google.com' || /(^|\.)google\.[a-z.]+$/.test(host);
    return ok ? u.toString() : undefined;
  } catch {
    return undefined;
  }
};
