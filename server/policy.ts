// Who may read / write each data key.
//
//  content  – website content managed from the admin panel. Everyone can read
//             it, only the admin can change it.
//  inbox    – things visitors submit (leads, bookings, claims ...). Visitors
//             may only ADD new items; only the admin can read the full list.
//             Brokers / affiliates additionally see and update items that
//             belong to them.
//  accounts – broker / affiliate profiles. Passwords never leave the server.
import type { Principal } from './auth';

export type KeyKind = 'content' | 'inbox' | 'accounts';

export interface KeyPolicy {
  kind: KeyKind;
  /** Max new items a single IP may add per hour (non-admin). */
  insertPerHour?: number;
  /** Max JSON size of one inserted item (non-admin). */
  maxItemBytes?: number;
  /** Does this record belong to the signed-in broker / affiliate? */
  ownerOf?: (value: any, p: Principal) => boolean;
  /** May a non-admin add new items? (default: true for inbox, false for content) */
  canInsert?: (p: Principal) => boolean;
  /** Clean up a new item from a non-admin before it is stored. */
  prepareInsert?: (value: any, p: Principal) => any;
  /** Merge an owner's update into the stored record. */
  prepareOwnerUpdate?: (existing: any, incoming: any, p: Principal) => any;
  /** Non-admin visitors can see these items of a content collection. */
  publicFilter?: (value: any, p: Principal) => boolean;
  /** Remove private fields before sending to a non-admin. */
  publicView?: (value: any) => any;
  /** Fields forced to strings on items from non-admins (missing -> ''). */
  stringFields?: string[];
  /** Of those, the ones that must not be empty (item is rejected). */
  requiredFields?: string[];
  /** Fields forced to arrays. */
  arrayFields?: string[];
  /**
   * Visitors must be signed in (owner / broker / affiliate account) to add items.
   * 'always' = always; 'setting' = unless the admin turned off
   * "Require login for enquiries" in settings.
   */
  requiresLogin?: 'always' | 'setting';
  /** Extra check before a non-admin insert; return an error message to refuse. */
  beforeInsert?: (item: any, existing: any[], p: Principal, settings: any) => string | null;
}

export const isSignedIn = (p: Principal) => Boolean(p.userId || p.brokerId || p.affiliateId);

/** Items a signed-in visitor submitted themselves (readable in their account). */
export const submittedBy = (v: any, p: Principal) => Boolean(p.userId) && v?.submittedByUserId === p.userId;

/** Coerce a visitor-submitted item into a safe shape; null = reject. */
export function sanitizeItem(policy: KeyPolicy, item: any): any | null {
  if (!item || typeof item !== 'object' || Array.isArray(item)) return null;
  const out: any = { ...item, id: String(item.id) };
  for (const f of policy.stringFields || []) {
    const v = out[f];
    out[f] = v == null ? '' : typeof v === 'string' ? v.slice(0, 5000) : String(v).slice(0, 5000);
  }
  if ('status' in out && out.status === '' && (policy.stringFields || []).includes('status')) out.status = 'new';
  for (const f of policy.requiredFields || []) if (!String(out[f] || '').trim()) return null;
  for (const f of policy.arrayFields || []) if (!Array.isArray(out[f])) out[f] = [];
  return out;
}

const now = () => new Date().toISOString();
const isBroker = (p: Principal) => Boolean(p.brokerId);

const propertyOwnedBy = (v: any, p: Principal) =>
  (Boolean(p.brokerId) && (v?.brokerId === p.brokerId || v?.listedBy?.id === p.brokerId)) ||
  (Boolean(p.userId) && v?.ownerUserId === p.userId);

const CONTENT_KEYS = [
  'auricity_projects', 'auricity_offers', 'auricity_offer_categories', 'auricity_offers_page_config',
  'auricity_realtors', 'auricity_club_cards', 'auricity_cms_pages', 'auricity_home_page_config',
  'auricity_media_library', 'auricity_banner_ads', 'auricity_cms_blogs', 'auricity_training_blogs',
  'auricity_knowledge_hub_config', 'auricity_nav_config', 'auricity_contact_page_config',
  'auricity_custom_services', 'auricity_theme_config',
];

/** Settings fields that must never be sent to the browser of a non-admin. */
export const PRIVATE_SETTING_FIELDS = ['adminPin', 'superAdminPin'];

export const POLICIES: Record<string, KeyPolicy> = {
  ...Object.fromEntries(CONTENT_KEYS.map(k => [k, { kind: 'content' } as KeyPolicy])),

  auricity_settings: {
    kind: 'content',
    publicView: v => {
      if (!v || typeof v !== 'object') return v;
      const copy = { ...v };
      for (const f of PRIVATE_SETTING_FIELDS) delete copy[f];
      return copy;
    },
  },

  // Properties: visitors see approved + published listings. Owners can post
  // (always pending admin approval), approved brokers can post and edit their
  // own listings.
  auricity_properties: {
    kind: 'content',
    stringFields: ['title', 'description', 'locality', 'address', 'city', 'propertyType', 'listingType', 'priceDisplay'],
    requiredFields: ['title'],
    arrayFields: ['images', 'amenities'],
    insertPerHour: 10,
    maxItemBytes: 12 * 1024 * 1024,
    canInsert: () => true,
    requiresLogin: 'always',
    ownerOf: propertyOwnedBy,
    // Owners get a limited number of free listings per account.
    beforeInsert: (_item, existing, p, settings) => {
      if (!p.userId || p.brokerId) return null;
      const limit = Number(settings?.freeListingLimit ?? 2);
      const used = existing.filter(v => v?.ownerUserId === p.userId).length;
      return used >= limit
        ? `Aapki ${limit} free listings poori ho chuki hain. Aur property list karne ke liye Auricity team se WhatsApp par baat karein.`
        : null;
    },
    publicFilter: (v, p) =>
      propertyOwnedBy(v, p) || (v?.published !== false && (v?.approvalStatus ?? 'approved') === 'approved'),
    prepareInsert: (v, p) => {
      const base = { ...v, createdAt: v?.createdAt || now() };
      if (isBroker(p)) return { ...base, brokerId: p.brokerId };
      return { ...base, ownerUserId: p.userId, approvalStatus: 'pending', published: false, verified: false, featured: false, showOnHomepage: false };
    },
    prepareOwnerUpdate: (existing, incoming) => ({
      ...incoming,
      brokerId: existing?.brokerId,
      ownerUserId: existing?.ownerUserId,
      published: existing?.published,
      showOnHomepage: existing?.showOnHomepage,
      verified: existing?.verified ?? false,
      featured: existing?.featured ?? false,
      approvalStatus: existing?.approvalStatus ?? incoming?.approvalStatus,
      updatedAt: now(),
    }),
  },

  // Leads: anyone can send an enquiry. Brokers see / update leads assigned to
  // them and can add their own CRM leads.
  auricity_leads: {
    kind: 'inbox',
    stringFields: ['name', 'phone', 'email', 'propertyTitle', 'preferredLocality', 'status', 'source', 'message'],
    requiredFields: ['name', 'phone'],
    insertPerHour: 20,
    requiresLogin: 'setting',
    ownerOf: (v, p) => Boolean(p.brokerId) && v?.assignedBrokerId === p.brokerId,
    prepareInsert: (v, p) => ({
      ...v,
      ...(isBroker(p) && !v?.assignedBrokerId ? { assignedBrokerId: p.brokerId } : {}),
      ...(!isBroker(p) ? { assignedBrokerId: undefined, assignedBrokerName: undefined, notes: undefined } : {}),
      createdAt: now(),
    }),
    prepareOwnerUpdate: (existing, incoming, p) => ({ ...existing, ...incoming, assignedBrokerId: p.brokerId, updatedAt: now() }),
  },

  auricity_bookings: { kind: 'inbox', insertPerHour: 20, requiresLogin: 'setting', stringFields: ['serviceId', 'serviceTitle', 'userName', 'userPhone', 'locality', 'date', 'status'], requiredFields: ['userName', 'userPhone'] },
  auricity_offer_claims: { kind: 'inbox', insertPerHour: 20, requiresLogin: 'setting', stringFields: ['offerId', 'name', 'email', 'phone', 'status'], requiredFields: ['name', 'phone'] },
  auricity_offer_analytics: { kind: 'inbox', insertPerHour: 300, maxItemBytes: 2048, stringFields: ['offerId', 'eventType', 'createdAt'] },
  auricity_service_provider_registrations: { kind: 'inbox', insertPerHour: 10, maxItemBytes: 4 * 1024 * 1024, stringFields: ['phone', 'status'], requiredFields: ['phone'] },
  auricity_free_property_postings: { kind: 'inbox', insertPerHour: 10, requiresLogin: 'always' },
  auricity_contact_messages: { kind: 'inbox', canInsert: () => false },

  auricity_broker_access_requests: {
    kind: 'inbox',
    insertPerHour: 20,
    canInsert: isBroker,
    ownerOf: (v, p) => Boolean(p.brokerId) && v?.brokerId === p.brokerId,
    prepareInsert: (v, p) => ({ ...v, brokerId: p.brokerId, status: 'pending' }),
  },
  auricity_broker_messages: {
    kind: 'inbox',
    insertPerHour: 60,
    canInsert: isBroker,
    ownerOf: (v, p) => Boolean(p.brokerId) && v?.brokerId === p.brokerId,
    prepareInsert: (v, p) => ({ ...v, brokerId: p.brokerId }),
    prepareOwnerUpdate: (existing, incoming) => ({ ...existing, ...incoming, brokerId: existing.brokerId }),
  },

  auricity_affiliate_referrals_v1: {
    kind: 'inbox',
    stringFields: ['propertyTitle', 'propertyType', 'listingNature', 'locality', 'ownerName', 'ownerPhone', 'affiliateName', 'affiliatePhone', 'expectedPrice'],
    requiredFields: ['ownerPhone'],
    insertPerHour: 30,
    canInsert: p => Boolean(p.affiliateCode),
    ownerOf: (v, p) => Boolean(p.affiliateCode) && v?.affiliateId === p.affiliateCode,
    prepareInsert: (v, p) => ({ ...v, affiliateId: p.affiliateCode, dealStatus: 'Open', payoutStatus: 'Pending', submittedAt: v?.submittedAt || now() }),
    // Affiliates may edit their own referral details but never deal / payout status.
    prepareOwnerUpdate: (existing, incoming) => ({
      ...incoming,
      affiliateId: existing.affiliateId,
      dealStatus: existing.dealStatus,
      dealAmount: existing.dealAmount,
      commissionReward: existing.commissionReward,
      payoutStatus: existing.payoutStatus,
      payoutTxId: existing.payoutTxId,
      payoutDate: existing.payoutDate,
      adminNotes: existing.adminNotes,
    }),
  },

  // Broker / affiliate profiles. Handled together with auth (see accounts.ts).
  auricity_broker_applications_v1: { kind: 'accounts', insertPerHour: 5, maxItemBytes: 6 * 1024 * 1024 },
  auricity_affiliate_applications_v1: { kind: 'accounts', insertPerHour: 5, maxItemBytes: 2 * 1024 * 1024 },
  auricity_account_registry: { kind: 'accounts', canInsert: () => false },
};

export const VALID_KEY = /^auricity_[a-z0-9_]{1,80}$/;

export function getPolicy(key: string): KeyPolicy | undefined {
  return POLICIES[key];
}
