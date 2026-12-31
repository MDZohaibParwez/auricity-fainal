import React, { useState } from 'react';
import { Building2, CalendarCheck, Eye, Home, KeyRound, LogOut, MessageSquare, Plus, Trash2, UserRound } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { postJson } from '../../utils/apiStore';
import { passwordProblem, PASSWORD_HINT } from '../../utils/password';
import { daysLeft, expiryLabel, usePackages } from '../../utils/packages';
import { CheckoutTarget, PackageCheckout } from '../packages/PackageCheckout';
import { MyPayments } from '../packages/MyPayments';

const statusOf = (p: any): { label: string; cls: string } => {
  if (p.approvalStatus === 'rejected') return { label: 'Rejected', cls: 'bg-red-50 text-red-700 border-red-200' };
  if (p.approvalStatus === 'pending' || p.published === false) return { label: 'Pending Approval', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
  if ((daysLeft(p.expiresAt) ?? 1) < 0) return { label: 'Expired', cls: 'bg-slate-100 text-slate-600 border-slate-200' };
  return { label: 'Live', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
};

/** Owner / buyer account panel: their listings, enquiries, bookings and password. */
export const MyAccountView: React.FC = () => {
  const {
    currentUser, accountKind, allProperties, leads, serviceBookings, offerClaims, settings,
    setActiveView, navigateToPropertyDetail, deleteProperty, logoutAccount, showToast,
  } = useApp();
  const [pw, setPw] = useState({ current: '', next: '' });
  const [pwBusy, setPwBusy] = useState(false);
  const packages = usePackages();
  const paid = packages?.paymentsEnabled ? packages.owner.filter(p => p.price > 0 && !p.hidden) : [];
  const packageName = (id: string) => [...(packages?.owner || []), ...(packages?.mine?.owner || [])].find(p => p.id === id)?.name || (id === 'owner_premium' ? 'Premium' : 'Free');
  const [buying, setBuying] = useState<CheckoutTarget | null>(null);

  if (accountKind !== 'user' || !currentUser) {
    // Brokers and affiliates have their own dashboards.
    const target = accountKind === 'broker' ? 'broker-dashboard' : accountKind === 'affiliate' ? 'affiliate-dashboard' : 'signin';
    return (
      <div className="min-h-[60vh] flex items-center justify-center p-6">
        <div className="max-w-md w-full rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-sm space-y-4">
          <UserRound className="mx-auto h-10 w-10 text-[#214E9B]" />
          <h1 className="text-xl font-black text-slate-900">{accountKind ? 'Aapka dashboard' : 'Apne account mein Sign In karein'}</h1>
          <button onClick={() => setActiveView(target)} className="w-full rounded-2xl bg-[#102B59] px-5 py-3 text-sm font-black text-white">
            {accountKind ? 'Open my dashboard' : 'Sign In / Register'}
          </button>
        </div>
      </div>
    );
  }

  const me = currentUser.id;
  const myListings = allProperties.filter((p: any) => p.ownerUserId === me);
  const myLeads = leads.filter((l: any) => l.submittedByUserId === me);
  const myBookings = serviceBookings.filter((b: any) => b.submittedByUserId === me);
  const myClaims = offerClaims.filter((c: any) => c.submittedByUserId === me);
  const limit = Number(settings.freeListingLimit ?? 2);

  const changePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    const weak = passwordProblem(pw.next);
    if (weak) return showToast(weak, 'error');
    setPwBusy(true);
    const r = await postJson('/api/auth/user/change-password', { id: me, currentPassword: pw.current, newPassword: pw.next });
    setPwBusy(false);
    if (!r.ok) return showToast(r.data?.error || 'Password change nahi hua.', 'error');
    setPw({ current: '', next: '' });
    showToast('Password badal gaya.', 'success');
  };

  const card = 'rounded-3xl border border-slate-200 bg-white p-5 sm:p-6 shadow-sm';

  return (
    <div className="min-h-screen bg-[#F7F8FA] py-8">
      <div className="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
        <div className={`${card} flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between`}>
          <div className="flex items-center gap-4">
            <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-xl font-black text-[#214E9B]">
              {(currentUser.name || 'U').charAt(0).toUpperCase()}
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-[#F2621E]">My Auricity Account</p>
              <h1 className="text-xl font-black text-slate-900 sm:text-2xl">{currentUser.name}</h1>
              <p className="text-xs text-slate-500">{currentUser.email} • {currentUser.phone} • ID: {me}</p>
            </div>
          </div>
          <div className="flex gap-2">
            <button onClick={() => setActiveView('post-property')} className="flex items-center gap-1.5 rounded-xl bg-[#F2621E] px-4 py-2.5 text-xs font-black text-white"><Plus className="h-4 w-4" /> Post Property</button>
            <button onClick={logoutAccount} className="flex items-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-700"><LogOut className="h-4 w-4" /> Logout</button>
          </div>
        </div>

        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          {[
            ['My Listings', `${myListings.length} / ${limit} free`, Home],
            ['Enquiries Sent', myLeads.length, MessageSquare],
            ['Service Bookings', myBookings.length, CalendarCheck],
            ['Offer Claims', myClaims.length, Building2],
          ].map(([label, value, Icon]: any) => (
            <div key={label} className={card}>
              <Icon className="h-5 w-5 text-[#214E9B]" />
              <p className="mt-2 text-xl font-black text-slate-900">{value}</p>
              <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">{label}</p>
            </div>
          ))}
        </div>

        <section className={card}>
          <h2 className="mb-4 text-base font-black text-slate-900">My Properties</h2>
          {myListings.length === 0 ? (
            <p className="text-sm text-slate-500">Abhi koi property list nahi ki. <button onClick={() => setActiveView('post-property')} className="font-black text-[#214E9B]">Free mein list karein →</button></p>
          ) : (
            <div className="space-y-3">
              {myListings.map((p: any) => {
                const st = statusOf(p);
                const renew = paid.find(x => x.id === p.listingPackage);
                const offer = renew || (paid.length === 1 ? paid[0] : undefined);   // several to choose from: on the packages page
                return (
                  <div key={p.id} className="flex flex-col gap-3 rounded-2xl border border-slate-100 bg-slate-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3 min-w-0">
                      <img loading="lazy" decoding="async" src={p.images?.[0]} alt="" className="h-14 w-20 shrink-0 rounded-xl object-cover bg-slate-200" />
                      <div className="min-w-0">
                        <p className="truncate text-sm font-black text-slate-900">{p.title}</p>
                        <p className="text-xs text-slate-500">{p.locality} • {p.priceDisplay}</p>
                        {p.listingPackage && (
                          <p className="text-[10px] font-bold text-[#214E9B]">
                            {packageName(p.listingPackage)} listing{p.expiresAt && st.label !== 'Expired' ? ` • ${expiryLabel(p.expiresAt)}` : ''}
                          </p>
                        )}
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className={`rounded-full border px-2.5 py-1 text-[10px] font-black ${st.cls}`}>{st.label}</span>
                      {paid.length > 0 && st.label !== 'Rejected' && p.status !== 'Sold' && (
                        <button onClick={() => (offer ? setBuying({ group: 'owner', pkg: offer, listingId: p.id }) : setActiveView('packages'))} className="rounded-lg bg-[#F2621E] px-3 py-2 text-[11px] font-black text-white">
                          {renew ? 'Renew karein' : `${offer?.name || 'Package'} lein`}
                        </button>
                      )}
                      {st.label === 'Live' && <button onClick={() => navigateToPropertyDetail(p.id)} className="rounded-lg border border-slate-200 bg-white p-2 text-slate-600" title="View"><Eye className="h-4 w-4" /></button>}
                      <button
                        onClick={() => { if (window.confirm(`"${p.title}" delete karein?`)) deleteProperty(p.id); }}
                        className="rounded-lg border border-red-100 bg-white p-2 text-red-600" title="Delete"
                      ><Trash2 className="h-4 w-4" /></button>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
          <p className="mt-3 text-[11px] text-slate-400">Nayi listing admin approve karne ke baad website par live hoti hai. Expired listing website se hat jaati hai. <button onClick={() => setActiveView('packages')} className="font-black text-[#214E9B]">Packages dekhein</button></p>
        </section>

        <MyPayments className={card} />

        <div className="grid gap-6 lg:grid-cols-2">
          <section className={card}>
            <h2 className="mb-4 text-base font-black text-slate-900">My Enquiries & Bookings</h2>
            {myLeads.length + myBookings.length + myClaims.length === 0 ? (
              <p className="text-sm text-slate-500">Abhi koi enquiry ya booking nahi.</p>
            ) : (
              <ul className="space-y-2 text-sm">
                {myLeads.map((l: any) => <li key={l.id} className="rounded-xl bg-slate-50 px-3 py-2"><b>Enquiry:</b> {l.propertyTitle || 'General'} <span className="text-xs text-slate-500">• {String(l.status || 'new')} • {String(l.createdAt || '').slice(0, 10)}</span></li>)}
                {myBookings.map((b: any) => <li key={b.id} className="rounded-xl bg-slate-50 px-3 py-2"><b>Booking:</b> {b.serviceTitle} <span className="text-xs text-slate-500">• {b.date} • {b.status}</span></li>)}
                {myClaims.map((c: any) => <li key={c.id} className="rounded-xl bg-slate-50 px-3 py-2"><b>Offer claim</b> <span className="text-xs text-slate-500">• {c.status} • {String(c.createdAt || '').slice(0, 10)}</span></li>)}
              </ul>
            )}
          </section>

          <section className={card}>
            <h2 className="mb-4 flex items-center gap-2 text-base font-black text-slate-900"><KeyRound className="h-4 w-4" /> Change Password</h2>
            <form onSubmit={changePassword} className="space-y-3">
              <input type="password" required value={pw.current} onChange={e => setPw(v => ({ ...v, current: e.target.value }))} placeholder="Current password" className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#214E9B]" />
              <input type="password" required value={pw.next} onChange={e => setPw(v => ({ ...v, next: e.target.value }))} placeholder={`New password (${PASSWORD_HINT})`} className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#214E9B]" />
              <button disabled={pwBusy} className="w-full rounded-xl bg-[#102B59] py-2.5 text-sm font-black text-white disabled:opacity-60">{pwBusy ? 'Saving…' : 'Update Password'}</button>
            </form>
          </section>
        </div>
      </div>
      {buying && <PackageCheckout target={buying} onClose={() => setBuying(null)} />}
    </div>
  );
};
