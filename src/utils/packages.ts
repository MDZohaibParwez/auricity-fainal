// Listing packages (owner / broker / builder). The price list lives on the
// server (api/lib/packages.php, GET /api/packages) so the website, the admin
// panel and the server limits always agree.
import { useEffect, useState } from 'react';
import { authFetch } from './apiStore';

export interface OwnerPackage { id: string; name: string; price: number; days: number; images: number; video: boolean; premiumBadge: boolean; whatsappEnquiry: boolean }
export interface BrokerPackage {
  id: string; name: string; price: number; days: number; listings: number; images: number; featured: number; video: boolean;
  profile: string; enquiry: string; dashboard: boolean; verifiedBadge: boolean; leadHistory: boolean; performanceReport: boolean;
}
export interface BuilderPackage {
  id: string; name: string; price: number; days: number; projects: number; images: number; video: boolean; reel: boolean; brochure: boolean;
  projectPage: boolean; featured: boolean; homepageBannerDays: number; socialPostsPerMonth: number; enquiryDashboard: boolean;
}
export interface PackageList {
  /** Can this visitor pay online right now? (With Razorpay test keys only the admin can.) */
  paymentsEnabled: boolean;
  paymentTest?: boolean;
  paymentNote: string;
  owner: OwnerPackage[];
  broker: BrokerPackage[];
  builder: BuilderPackage[];
}

let cache: PackageList | null = null;
let pending: Promise<PackageList | null> | null = null;

export function loadPackages(): Promise<PackageList | null> {
  if (cache) return Promise.resolve(cache);
  if (!pending) {
    pending = authFetch('/api/packages', { cache: 'no-store' })
      .then(r => (r.ok ? r.json() : null))
      .then(d => (cache = (d && d.value) || null))
      .catch(() => null)
      .finally(() => { pending = null; });
  }
  return pending;
}

/** The package price list (null while loading or if the server can't be reached). */
export function usePackages(): PackageList | null {
  const [list, setList] = useState<PackageList | null>(cache);
  useEffect(() => {
    let alive = true;
    if (!cache) loadPackages().then(l => { if (alive) setList(l); });
    // Admin signed in or out: whether payment is open may have changed.
    const again = () => { cache = null; loadPackages().then(l => { if (alive && l) setList(l); }); };
    const events = ['auricity-auth-changed', 'auricity-packages-changed'];
    events.forEach(e => window.addEventListener(e, again));
    return () => { alive = false; events.forEach(e => window.removeEventListener(e, again)); };
  }, []);
  return list;
}

export function findPackage<T extends { id: string }>(list: T[] | undefined, id?: string | null): T | undefined {
  if (!list || !list.length) return undefined;
  return list.find(p => p.id === id) || list[0];
}

/** A broker's current package id (falls back to Free once a paid package has run out). */
export function brokerPackageId(account: { package?: string; packageExpiry?: string } | null | undefined): string {
  const id = account?.package || 'broker_free';
  if (id !== 'broker_free' && account?.packageExpiry && new Date(account.packageExpiry).getTime() < Date.now()) return 'broker_free';
  return id;
}

export const formatRupees = (n: number) => (n > 0 ? `₹${n.toLocaleString('en-IN')}` : '₹0');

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
