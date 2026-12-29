// Title, description and canonical address of the page on the screen.
// api/lib/share.php writes the same three into the HTML; this keeps them right while people move inside the website.
import seo from '../../api/lib/page_seo.json';

type Row = [string | null, string, string, string];
export const PAGE_SEO = seo as unknown as Record<string, Row>;

export const setPageHead = (title: string, description?: string, path?: string): (() => void) => {
  const before = document.title;
  const oldLink = document.head.querySelector('link[rel="canonical"]')?.getAttribute('href');
  document.title = title;
  const tag = (sel: string, make: () => HTMLElement) => document.head.querySelector<HTMLElement>(sel) || document.head.appendChild(make());
  if (description) tag('meta[name="description"]', () => Object.assign(document.createElement('meta'), { name: 'description' })).setAttribute('content', description);
  if (path) tag('link[rel="canonical"]', () => Object.assign(document.createElement('link'), { rel: 'canonical' })).setAttribute('href', window.location.origin + path);
  return () => { document.title = before; if (path && oldLink) document.head.querySelector('link[rel="canonical"]')?.setAttribute('href', oldLink); };
};

/** Same rule as listing_search_title() in api/lib/share.php: what it is and where, not the slogan. */
export const listingSearchTitle = (v: any, isProject: boolean): string => {
  const own = String(v.seoTitle || '').trim(); if (own) return own;
  const name = v.title || v.name || '';
  const area = String(v.locality || '').replace(/^.*,\s*/, '').trim();
  if (isProject) return `${name}${area ? `, ${area}` : ''}, Chhatrapati Sambhajinagar | Auricity`;
  const type = String(v.propertyType || '').trim(); if (!type) return `${name} | Auricity`;
  const bhk = parseInt(v.bhk || v.bedrooms || 0, 10) || 0; const price = String(v.priceDisplay || '').trim();
  return `${bhk ? `${bhk} BHK ` : ''}${type}${v.listingType === 'rent' ? ' for rent' : ' for sale'} in ${area || 'Chhatrapati Sambhajinagar'}${price ? `, ${price}` : ''} | Auricity`;
};
