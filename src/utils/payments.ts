// Online payment for listing packages. The server makes the order (price from
// its own list), Razorpay's window takes the card / UPI details, and the server
// checks with Razorpay before a package starts. Nothing here decides anything.
import { authFetch, postJson } from './apiStore';

export interface BillingDetails { name: string; company: string; phone: string; email: string; address: string; state: string; gstin: string }
export interface Payment {
  id: string; status: 'created' | 'paid' | 'part_refunded' | 'refunded' | 'review'; test: boolean; confirming: boolean;
  group: 'owner' | 'broker' | 'builder'; packageId: string; packageName: string; days: number; for: string;
  amount: number; refunded: number; createdAt: number; paidAt: number | null;
  activation: { state: 'active' | 'waiting_approval' | 'needs_project' | 'needs_admin'; until?: string; message?: string } | null;
  invoice: { number: string; url: string } | null;
}
export interface AdminPayment extends Payment {
  customer: BillingDetails; orderId: string; paymentId: string | null; method: string; problem: string; lastError: string; extraPayments: string[];
  projects: string[]; projectLimit: number; tax: { taxable: number; cgst: number; sgst: number; igst: number } | null;
}
export interface PaymentSettings {
  enabled: boolean; gstRate: number | null; sac: string; prefix: string; itemText: string; businessName: string; proprietor: string; address: string; gstin: string; phone: string; email: string;
}
export interface AdminPaymentState { settings: PaymentSettings; problems: string[]; mode: 'none' | 'test' | 'live'; on: boolean; webhookUrl: string; received: number; count: number }
export interface CheckoutOptions {
  open: boolean; test: boolean; gstRate: number | null; homeState: string; states: Record<string, string>;
  broker: { package: string; until: string | null } | null;
  projects: { id: string; name: string; package: string; until: string }[];
  customer: BillingDetails | null;
}
/** `total` = what the customer saw as the amount to pay, GST included. */
export interface OrderInput { packageId: string; price: number; total: number; days?: number; customer: BillingDetails; listingId?: string; projectName?: string; renew?: boolean }

export async function getJson<T>(url: string): Promise<T | null> {
  try { const r = await authFetch(url, { cache: 'no-store' }); return r.ok ? await r.json() : null; } catch { return null; }
}

let script: Promise<boolean> | null = null;
/** Razorpay's own payment window, loaded only when somebody pays. */
function loadCheckout(): Promise<boolean> {
  if ((window as any).Razorpay) return Promise.resolve(true);
  if (!script) {
    script = new Promise<boolean>(done => {
      const s = document.createElement('script');
      s.src = 'https://checkout.razorpay.com/v1/checkout.js';
      s.onload = () => done(Boolean((window as any).Razorpay));
      s.onerror = () => { s.remove(); done(false); };
      document.head.appendChild(s);
    }).then(ok => { if (!ok) script = null; return ok; });
  }
  return script;
}

const isPaid = (p?: Payment | null) => !!p && ['paid', 'part_refunded', 'refunded'].includes(p.status);
const wait = (ms: number) => new Promise(r => setTimeout(r, ms));

async function checkPayment(id: string): Promise<Payment | null> {
  const r = await postJson<{ payment?: Payment }>(`/api/payments/${id}/check`, {});
  return r.ok ? r.data.payment || null : null;
}

export type PayResult = { ok: true; payment: Payment } | { ok: false; waiting?: boolean; error: string };

/** The whole payment: order → Razorpay window → check. `onConfirming` runs once the money is on its way. */
export async function payForPackage(input: OrderInput, onConfirming: () => void): Promise<PayResult> {
  const [order, loaded] = await Promise.all([
    postJson<{ id?: string; checkout?: any; alreadyPaid?: boolean; payment?: Payment }>('/api/payments/order', input),
    loadCheckout(),
  ]);
  if (!order.ok) return { ok: false, error: order.data?.error || 'Payment shuru nahi ho paya. Dobara try karein.' };
  if (order.data.alreadyPaid && order.data.payment) return { ok: true, payment: order.data.payment };
  if (!loaded || !order.data.id) return { ok: false, error: 'Payment window nahi khul payi. Internet check karke dobara try karein.' };
  const id = order.data.id;

  let lastError = '';
  const answer = await new Promise<any | null>(done => {
    const rz = new (window as any).Razorpay({
      ...order.data.checkout,
      theme: { color: '#1E4FA8' },
      handler: (r: any) => done(r),
      modal: { confirm_close: true, ondismiss: () => done(null) },
    });
    rz.on('payment.failed', (r: any) => { lastError = String(r?.error?.description || ''); });
    rz.open();
  });

  onConfirming();
  if (!answer) {
    // Window closed. A UPI payment may still have gone through.
    const p = await checkPayment(id);
    if (isPaid(p)) return { ok: true, payment: p! };
    return { ok: false, error: lastError ? `Payment nahi hua: ${lastError}` : 'Payment poora nahi hua. Chahein to dobara try karein.' };
  }
  const v = await postJson<{ payment?: Payment }>('/api/payments/verify', { id, ...answer });
  let p: Payment | null = v.data.payment || null;
  for (let i = 0; i < 8 && !isPaid(p) && p?.status !== 'review'; i++) { await wait(3000); p = (await checkPayment(id)) || p; }
  if (isPaid(p)) return { ok: true, payment: p! };
  return { ok: false, waiting: true, error: 'Payment ki confirmation aane mein time lag raha hai. Dobara payment na karein, confirm hote hi package aur bill apne aap aa jayega.' };
}

/** ₹2,999 or ₹3,538.82 */
export const rupeeText = (n: number) => `₹${n.toLocaleString('en-IN', { minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2 })}`;
export const dayText = (v?: string | number | null) => (v ? new Date(v).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' }) : '');
export const paymentLabel: Record<Payment['status'], string> = { created: 'Confirm ho raha hai', paid: 'Paid', part_refunded: 'Kuch refund hua', refunded: 'Refunded', review: 'Check ho raha hai' };
