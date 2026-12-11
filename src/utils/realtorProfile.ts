import type { Realtor } from '../types';

const slugify = (s: string) =>
  String(s || '').toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

/**
 * The public URL key for a broker: their name slug, made unique with a short
 * id suffix when two brokers share a name. Stable as long as the name and id
 * stay the same.
 */
export const realtorKey = (r: Realtor, all: Realtor[]): string => {
  const base = slugify(r.slug || r.websiteConfig?.slug || r.name) || 'broker';
  const clash = all.some(o => o.id !== r.id && (slugify(o.slug || o.websiteConfig?.slug || o.name) || 'broker') === base);
  if (!clash) return base;
  const suffix = slugify(String(r.id)).replace(/-/g, '').slice(-6) || 'x';
  return `${base}-${suffix}`;
};

export const findRealtorByKey = (key: string, all: Realtor[]): Realtor | undefined => {
  const k = decodeURIComponent(String(key || '')).toLowerCase().replace(/\/+$/, '');
  if (!k) return undefined;
  return all.find(r => realtorKey(r, all) === k)
    || all.find(r => String(r.id).toLowerCase() === k)
    || all.find(r => slugify(r.slug || r.name) === k);
};

export const realtorKeyFromPath = (path = window.location.pathname): string | null => {
  const m = path.match(/^\/realtors\/([^/]+)\/?$/);
  return m ? decodeURIComponent(m[1]) : null;
};

export const realtorProfileUrl = (r: Realtor, all: Realtor[]): string =>
  `${window.location.origin}/realtors/${encodeURIComponent(realtorKey(r, all))}`;

export const REALTOR_ROUTE_EVENT = 'auricity-realtor-route';

/** Open a broker's public profile page with its own shareable URL. */
export const openRealtorProfile = (
  r: Realtor,
  all: Realtor[],
  setActiveView: (view: string) => void,
) => {
  const path = `/realtors/${encodeURIComponent(realtorKey(r, all))}`;
  try { window.history.pushState({ type: 'view', view: 'realtor-profile' }, '', path); } catch {}
  setActiveView('realtor-profile');
  window.dispatchEvent(new Event(REALTOR_ROUTE_EVENT));
  window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
};
