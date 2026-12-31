import React, { useEffect, useMemo, useState } from 'react';
import { CheckCircle2, FileText, Loader2, ShieldCheck, X } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { getAuthToken } from '../../utils/apiStore';
import { useModalBackHandler } from '../../utils/useModalBackHandler';
import { gstOn, validityText } from '../../utils/packages';
import { BillingDetails, CheckoutOptions, dayText, getJson, Payment, payForPackage, rupeeText } from '../../utils/payments';

export type PackageGroup = 'owner' | 'broker' | 'builder';
export interface CheckoutTarget { group: PackageGroup; pkg: { id: string; name: string; price: number; days: number; projects?: number }; listingId?: string }

const inputCls = 'mt-1 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-[#1E4FA8]';
const Field: React.FC<{ label: string; children: React.ReactNode; wide?: boolean }> = ({ label, children, wide }) => (
  <label className={`block text-xs font-bold text-slate-700 ${wide ? 'sm:col-span-2' : ''}`}>{label}{children}</label>
);

/** Bill details → Razorpay's payment window → package + GST bill. */
export const PackageCheckout: React.FC<{ target: CheckoutTarget; onClose: () => void }> = ({ target, onClose }) => {
  const { group, pkg } = target;
  const { currentUser, allProperties, setActiveView, showToast } = useApp();
  const [opts, setOpts] = useState<CheckoutOptions | null>(null);
  const [step, setStep] = useState<'form' | 'paying' | 'confirming' | 'done' | 'waiting'>('form');
  const [error, setError] = useState('');
  const [payment, setPayment] = useState<Payment | null>(null);
  const [listingId, setListingId] = useState(target.listingId || '');
  const [projectName, setProjectName] = useState('');
  const [renew, setRenew] = useState(false);
  const [c, setC] = useState<BillingDetails>({ name: currentUser?.name || '', company: '', phone: currentUser?.phone || '', email: currentUser?.email || '', address: '', state: '', gstin: '' });
  const busy = step === 'paying' || step === 'confirming';
  const close = () => { if (!busy) onClose(); };
  useModalBackHandler(true, close);

  useEffect(() => {
    void getJson<CheckoutOptions>('/api/payments/options').then(o => {
      if (!o) return setError('Server se connect nahi ho paya. Page dobara kholein.');
      setOpts(o);
      setRenew(group === 'builder' && o.projects.length > 0);
      setC(prev => (o.customer ? { ...prev, ...o.customer } : { ...prev, state: o.homeState }));
    });
  }, [group]);

  // Owner packages need an owner account, broker packages a broker account.
  const signedIn = group === 'broker' ? !!getAuthToken('broker') : group === 'owner' ? !!getAuthToken('user') : !!(getAuthToken('user') || getAuthToken('broker'));
  const listings = useMemo(() => allProperties.filter((p: any) => p.ownerUserId && p.ownerUserId === currentUser?.id && p.approvalStatus !== 'rejected' && p.status !== 'Sold'), [allProperties, currentUser]);
  const set = (k: keyof BillingDetails) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => {
    const v = k === 'gstin' ? e.target.value.toUpperCase().replace(/\s/g, '') : e.target.value;
    setC(prev => ({ ...prev, [k]: v, ...(k === 'gstin' && v.length >= 2 && opts?.states[v.slice(0, 2)] ? { state: v.slice(0, 2) } : {}) }));
  };
  const goSignIn = () => {
    try { sessionStorage.setItem('auricity_after_login', 'packages'); } catch {}
    onClose();
    setActiveView(group === 'broker' ? 'broker-login' : 'signin');
  };

  // GST comes on top of the price: CGST + SGST in the business's own state, IGST in any other.
  const rate = opts?.gstRate || 0;
  const buyerState = (c.gstin.length === 15 && c.gstin.slice(0, 2)) || c.state;
  const bill = gstOn(pkg.price, rate, !buyerState || buyerState === opts?.homeState);

  const pay = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    if (group === 'owner' && !listingId) return setError('Wo property chunein jiske liye package lena hai.');
    setStep('paying');
    const r = await payForPackage({ packageId: pkg.id, price: pkg.price, total: bill.total, days: pkg.days, customer: c, ...(group === 'owner' ? { listingId } : {}), ...(group === 'builder' ? { renew, projectName } : {}) }, () => setStep('confirming'));
    if (r.ok) {
      setPayment(r.payment);
      setStep('done');
      showToast('Payment ho gaya.', 'success');
      window.dispatchEvent(new CustomEvent('auricity-auth-changed')); // reload listings, package and payments
    } else {
      const { error: why, waiting } = r as { error: string; waiting?: boolean };
      setError(why);
      setStep(waiting ? 'waiting' : 'form');
    }
  };

  const same = group === 'broker' && opts?.broker?.package === pkg.id && opts.broker.until && new Date(opts.broker.until).getTime() > Date.now();

  return (
    <div className="fixed inset-0 z-[130] bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" role="dialog" aria-modal="true" aria-label="Package payment">
      <div className="w-full max-w-lg max-h-[92vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl bg-white p-5 sm:p-6 shadow-2xl space-y-4 text-slate-900">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2 className="text-lg font-black capitalize">{group} {pkg.name} package</h2>
            <p className="text-xs text-slate-500">{validityText(pkg.days)}{opts?.test && <b className="ml-2 text-amber-700">TEST MODE: asli paisa nahi katega</b>}</p>
          </div>
          <button type="button" onClick={close} disabled={busy} aria-label="Band karein" className="rounded-xl p-2 text-slate-400 hover:text-slate-700 disabled:opacity-40"><X className="h-5 w-5" /></button>
        </div>

        {step === 'done' && payment ? (
          <div className="space-y-4 text-center py-4" id="payment-done">
            <CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" />
            <p className="text-lg font-black">Payment ho gaya</p>
            <p className="text-sm text-slate-600">{payment.activation?.state === 'active' ? <>Package chalu hai, <b>{dayText(payment.activation.until)}</b> tak.</> : payment.activation?.message}</p>
            {payment.invoice && <a href={payment.invoice.url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-2 rounded-xl bg-[#1E4FA8] px-5 py-3 text-sm font-black text-white"><FileText className="h-4 w-4" /> GST Bill dekhein ({payment.invoice.number})</a>}
            <button type="button" onClick={onClose} className="block w-full text-xs font-bold text-slate-500">Band karein</button>
          </div>
        ) : step === 'waiting' ? (
          <div className="space-y-4 text-center py-4">
            <p className="text-sm font-bold text-amber-900 bg-amber-50 border border-amber-200 rounded-2xl p-4">{error}</p>
            <button type="button" onClick={onClose} className="w-full rounded-xl bg-[#1E4FA8] py-3 text-sm font-black text-white">Theek hai</button>
          </div>
        ) : !signedIn ? (
          <div className="space-y-4 text-center py-4">
            <p className="text-sm text-slate-600">{group === 'broker' ? 'Broker package ke liye pehle apne broker account se login karein.' : 'Package lene ke liye pehle apne account se Sign In karein.'}</p>
            <button type="button" onClick={goSignIn} className="w-full rounded-xl bg-[#1E4FA8] py-3 text-sm font-black text-white">{group === 'broker' ? 'Broker Login' : 'Sign In / Register'}</button>
          </div>
        ) : group === 'owner' && listings.length === 0 ? (
          <div className="space-y-4 text-center py-4">
            <p className="text-sm text-slate-600">{pkg.name} ek property ke liye hota hai. Pehle apni property post karein, phir uske liye {pkg.name} lein.</p>
            <button type="button" onClick={() => { onClose(); setActiveView('post-property'); }} className="w-full rounded-xl bg-[#F2621E] py-3 text-sm font-black text-white">Property post karein</button>
          </div>
        ) : !opts ? (
          <p className="py-10 text-center text-sm font-bold text-slate-500">{error || 'Load ho raha hai…'}</p>
        ) : (
          <form onSubmit={pay} className="space-y-4">
            {group === 'owner' && (
              <Field label="Kis property ke liye">
                <select value={listingId} onChange={e => setListingId(e.target.value)} className={inputCls} required>
                  <option value="">Property chunein</option>
                  {listings.map((p: any) => <option key={p.id} value={p.id}>{p.title}</option>)}
                </select>
              </Field>
            )}
            {group === 'builder' && opts.projects.length > 0 && (
              <Field label="Kis project ke liye">
                <select value={renew ? 'renew' : 'new'} onChange={e => setRenew(e.target.value === 'renew')} className={inputCls}>
                  <option value="renew">Renew: {opts.projects.map(p => p.name).join(', ')}</option>
                  <option value="new">Naya project</option>
                </select>
              </Field>
            )}
            {group === 'builder' && !renew && (
              <Field label="Project ka naam"><input value={projectName} onChange={e => setProjectName(e.target.value)} maxLength={160} required className={inputCls} /></Field>
            )}
            {same && <p className="rounded-xl bg-blue-50 px-3 py-2 text-xs font-bold text-[#1E4FA8]">Aapka package {dayText(opts.broker!.until)} tak hai. Naye din uske aage jud jayenge.</p>}

            <p className="text-xs font-black uppercase tracking-wider text-slate-500">GST bill ki details</p>
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Naam *"><input value={c.name} onChange={set('name')} autoComplete="name" maxLength={120} required className={inputCls} /></Field>
              <Field label="Mobile *"><input value={c.phone} onChange={set('phone')} inputMode="tel" autoComplete="tel" maxLength={16} required className={inputCls} /></Field>
              <Field label="Email *" wide><input type="email" value={c.email} onChange={set('email')} autoComplete="email" maxLength={160} required className={inputCls} /></Field>
              <Field label="Address *" wide><textarea rows={2} value={c.address} onChange={set('address')} autoComplete="street-address" maxLength={300} required className={inputCls} /></Field>
              <Field label="State *">
                <select value={c.state} onChange={set('state')} required className={inputCls}>
                  <option value="">State chunein</option>
                  {Object.entries(opts.states).sort((a, b) => a[1].localeCompare(b[1])).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
              </Field>
              <Field label="GSTIN (ho to)"><input value={c.gstin} onChange={set('gstin')} maxLength={15} autoCapitalize="characters" className={inputCls} /></Field>
              {c.gstin && <Field label="Company / firm ka naam" wide><input value={c.company} onChange={set('company')} maxLength={160} className={inputCls} /></Field>}
            </div>

            <div id="package-total" className="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 space-y-1.5 text-xs font-bold text-slate-600">
              <div className="flex justify-between"><span>Package price</span><span className="text-slate-900">{rupeeText(pkg.price)}</span></div>
              {bill.igst > 0
                ? <div className="flex justify-between"><span>IGST {rate}%</span><span className="text-slate-900">{rupeeText(bill.igst)}</span></div>
                : <><div className="flex justify-between"><span>CGST {rate / 2}%</span><span className="text-slate-900">{rupeeText(bill.cgst)}</span></div>
                  <div className="flex justify-between"><span>SGST {rate / 2}%</span><span className="text-slate-900">{rupeeText(bill.sgst)}</span></div></>}
              <div className="flex items-center justify-between border-t border-slate-200 pt-2"><span>Total, GST ke saath</span><span className="text-xl font-black text-[#1E4FA8]">{rupeeText(bill.total)}</span></div>
            </div>
            {error && <p role="alert" className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-bold text-red-700">{error}</p>}
            <button type="submit" disabled={busy} className="w-full rounded-xl bg-[#F2621E] py-3 text-sm font-black text-white disabled:opacity-60 inline-flex items-center justify-center gap-2">
              {busy ? <><Loader2 className="h-4 w-4 animate-spin" /> {step === 'confirming' ? 'Payment confirm ho raha hai…' : 'Payment window khul rahi hai…'}</> : `${rupeeText(bill.total)} pay karein`}
            </button>
            <p className="text-[11px] leading-relaxed text-slate-500 flex gap-1.5">
              <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-600" />
              <span>Payment Razorpay par hota hai, card ya UPI ki details Auricity ke paas nahi aati. Pehle <a href="/terms-and-conditions" target="_blank" rel="noopener" className="font-bold text-[#1E4FA8] underline">Terms & Conditions</a>, <a href="/refund-policy" target="_blank" rel="noopener" className="font-bold text-[#1E4FA8] underline">Refund & Cancellation Policy</a> aur <a href="/privacy-policy" target="_blank" rel="noopener" className="font-bold text-[#1E4FA8] underline">Privacy Policy</a> padh lein.</span>
            </p>
          </form>
        )}
      </div>
    </div>
  );
};
