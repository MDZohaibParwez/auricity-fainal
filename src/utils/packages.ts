// Listing packages (owner / broker / builder). The price list lives on the
// server (api/lib/packages.php, GET /api/packages) so the website, the admin
// panel and the server limits always agree.
import { useEffect, useState } from 'react';
import { authFetch } from './apiStore';

/** Every package: `hidden` = not on sale any more (only the admin gets those), `tag` = small label, `points` = extra lines. */
interface PackageBase { id: string; name: string; price: number; days: number; hidden: boolean; tag: string; points: string[] }
export interface OwnerPackage extends PackageBase { images: number; video: boolean; premiumBadge: boolean; whatsappEnquiry: boolean }
export interface BrokerPackage extends PackageBase {
  listings: number; images: number; featured: number; video: boolean;
  profile: string; enquiry: string; dashboard: boolean; verifiedBadge: boolean; leadHistory: boolean; performanceReport: boolean;
}
export interface BuilderPackage extends PackageBase {
  projects: number; images: number; video: boolean; reel: boolean; brochure: boolean;
  projectPage: boolean; featured: boolean; homepageBannerDays: number; socialPostsPerMonth: number; enquiryDashboard: boolean;
}
export interface PackageList {
  /** Can this visitor pay online right now? (With Razorpay test keys only the admin can.) */
  paymentsEnabled: boolean;
  paymentTest?: boolean;
  paymentNote: string;
  /** GST that comes on top of every price (null until the admin has filled it in). */
  gstRate?: number | null;
  owner: OwnerPackage[];
  broker: BrokerPackage[];
  builder: BuilderPackage[];
  /** What the signed-in person has now, with their own limits (also when it is off sale). */
  mine?: { broker?: BrokerPackage; owner?: OwnerPackage[] };
  /** Owner packages (and single listings) that show the Premium badge. */
  badge?: { packages: string[]; listings: string[] };
}

let cache: PackageList | null = null;
let pending: Promise<PackageList | null> | null = null;
let version = 0;

// Admin signed in or out (whether payment is open may have changed), or a package was
// changed: ask again. Here and not in the hook, because the page that shows the list
// is usually not open at that moment.
const CHANGED = ['auricity-auth-changed', 'auricity-packages-changed'];
CHANGED.forEach(e => window.addEventListener(e, () => { version++; cache = null; pending = null; }));

export function loadPackages(): Promise<PackageList | null> {
  if (cache) return Promise.resolve(cache);
  if (!pending) {
    const v = version;
    pending = authFetch('/api/packages', { cache: 'no-store' })
      .then(r => (r.ok ? r.json() : null))
      .then(d => { const list = (d && d.value) || null; if (v === version) cache = list; return list; })
      .catch(() => null)
      .finally(() => { if (v === version) pending = null; });
  }
  return pending;
}

/** The package price list (null while loading or if the server can't be reached). */
export function usePackages(needed = true): PackageList | null {
  const [list, setList] = useState<PackageList | null>(cache);
  useEffect(() => {
    if (!needed) return;
    let alive = true;
    const load = () => { loadPackages().then(l => { if (alive && l) setList(l); }); };
    load();
    CHANGED.forEach(e => window.addEventListener(e, load));
    return () => { alive = false; CHANGED.forEach(e => window.removeEventListener(e, load)); };
  }, [needed]);
  return list;
}

/** Does this listing show the Premium badge? (Asks the server only for owner package listings.) */
export function usePremiumBadge(listing: { id: string; listingPackage?: string }): boolean {
  const pk = listing.listingPackage || '';
  const owner = pk.startsWith('owner_');
  const badge = usePackages(owner)?.badge;
  if (!owner) return false;
  return badge ? badge.packages.includes(pk) || badge.listings.includes(listing.id) : pk === 'owner_premium';
}

/** The broker's own package with the limits they have (their old ones, if the admin lowered them later). */
export function brokerPackageOf(list: PackageList | null, account: { package?: string; packageExpiry?: string } | null | undefined): BrokerPackage | undefined {
  const id = brokerPackageId(account);
  return list?.mine?.broker?.id === id ? list.mine.broker : findPackage(list?.broker, id);
}

export const onSale = <T extends { hidden: boolean }>(list: T[]): T[] => list.filter(p => !p.hidden);
/** Name for the admin's package pickers. */
export const packageLabel = (p: { name: string; hidden: boolean }) => (p.hidden ? `${p.name} (band)` : p.name);

export function findPackage<T extends { id: string }>(list: T[] | undefined, id?: string | null): T | undefined {
  if (!list || !list.length) return undefined;
  return list.find(p => p.id === id) || list.find(p => p.id.endsWith('_free')) || list[0];
}

/** A broker's current package id (falls back to Free once a paid package has run out). */
export function brokerPackageId(account: { package?: string; packageExpiry?: string } | null | undefined): string {
  const id = account?.package || 'broker_free';
  if (id !== 'broker_free' && account?.packageExpiry && new Date(account.packageExpiry).getTime() < Date.now()) return 'broker_free';
  return id;
}

export const formatRupees = (n: number) => (n > 0 ? `₹${n.toLocaleString('en-IN')}` : '₹0');

/** GST on top of a package price, in rupees. The same sums as gst_add() in api/lib/payments.php, in whole paise. */
export function gstOn(price: number, rate: number, sameState = true) {
  const base = Math.round(price * 100), r = Math.round(rate * 100);
  const half = Math.floor((base * r + 10000) / 20000), whole = Math.floor((base * r + 5000) / 10000);
  const tax = sameState ? 2 * half : whole;
  return { cgst: sameState ? half / 100 : 0, sgst: sameState ? half / 100 : 0, igst: sameState ? 0 : whole / 100, tax: tax / 100, total: (base + tax) / 100 };
}

export function validityText(days: number): string {
  if (days >= 365 && days % 365 === 0) return days === 365 ? '1 year' : `${days / 365} years`;
  if (days >= 30 && days % 30 === 0) return days === 30 ? '30 days' : `${days / 30} months`;
  return `${days} days`;
}

/** Days left until an ISO date (negative when it has passed, null when there is none). */
export function daysLeft(iso?: string | null): number | null {
  if (!iso) return null;
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return null;
  return Math.ceil((t - Date.now()) / 86400000);
}

export function expiryLabel(iso?: string | null): string {
  const d = daysLeft(iso);
  if (d === null) return '';
  if (d < 0) return 'Expired';
  if (d === 0) return 'Aaj expire hogi';
  return `${d} din baaki`;
}

/** yyyy-mm-dd for <input type="date"> */
export const toDateInput = (iso?: string | null) => (iso ? String(iso).slice(0, 10) : '');
/** End of that day in India time, as ISO. */
export const fromDateInput = (v: string) => (v ? new Date(`${v}T23:59:59+05:30`).toISOString() : '');
