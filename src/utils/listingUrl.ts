// Every property / project has its own page address, e.g.
//   /properties/4-bhk-bungalow-satara-parisar-prop-1797792727677
// The id at the end finds the listing; the words in front are for people and Google.
// Old links with only the id keep working. The same rule lives in api/lib/share.php.
const words = (v: unknown): string =>
  String(v ?? '').toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

export type ListingKind = 'property' | 'project';

export function listingKey(item: any, kind: ListingKind = 'property'): string {
  const bhk = Number(item?.bhk || item?.bedrooms) || 0;
  const parts = kind === 'project'
    ? [words(item?.name || item?.title), words(item?.locality)]
    : [bhk ? `${bhk}-bhk` : '', words(item?.propertyType), item?.listingType === 'rent' ? 'for-rent' : '', words(item?.locality)];
  const slug = parts.filter(Boolean).join('-').slice(0, 80).replace(/-+$/, '');
  return slug ? `${slug}-${item.id}` : String(item.id);
}

export const listingPath = (item: any, kind: ListingKind = 'property'): string =>
  `/${kind === 'project' ? 'projects' : 'properties'}/${encodeURIComponent(listingKey(item, kind))}`;

export const listingUrl = (item: any, kind: ListingKind = 'property'): string => window.location.origin + listingPath(item, kind);

/** Find a listing by what stands in the address bar (plain id, or words + id). */
export function findListing<T extends { id: string }>(items: T[], key?: string | null): T | undefined {
  if (!key) return undefined;
  let k = key;
  try { k = decodeURIComponent(key); } catch {}
  k = k.replace(/\/+$/, '');
  return items.find(i => i.id === k) || items.find(i => k.endsWith(`-${i.id}`));
}
