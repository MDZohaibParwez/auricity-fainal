import React, { useState } from 'react';
import { ArrowLeft, Check, X, MessageSquare, Crown, Building2, UserRound, Briefcase } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { gstOn, onSale, usePackages, formatRupees, validityText } from '../../utils/packages';
import { rupeeText } from '../../utils/payments';
import { siteWa } from '../../utils/siteContact';
import { CheckoutTarget, PackageCheckout } from './PackageCheckout';

const Yes = () => <Check className="w-4 h-4 text-emerald-600 mx-auto" />;
const No = () => <X className="w-4 h-4 text-slate-300 mx-auto" />;
const cell = (v: boolean | string | number) =>
  typeof v === 'boolean' ? (v ? <Yes /> : <No />) : <span className="font-bold text-[var(--text-primary)]">{v}</span>;

const Tag: React.FC<{ text: string }> = ({ text }) => <span className="inline-block rounded-full bg-[#F2621E] px-2.5 py-0.5 text-[10px] font-black text-white">{text}</span>;
const Price: React.FC<{ n: number }> = ({ n }) => <>{formatRupees(n)}{n > 0 && <small className="text-[11px] font-bold"> + GST</small>}</>;
/** Extra lines the admin added to a package. */
const Points: React.FC<{ lines: string[] }> = ({ lines }) => <>{lines.map(t => <li key={t} className="flex justify-between items-center gap-2"><span>{t}</span><Check className="w-4 h-4 shrink-0 text-emerald-600" /></li>)}</>;

/** Plans & pricing page: owner, builder and broker listing packages. */
export const PackagesView: React.FC = () => {
  const { setActiveView } = useApp();
  const all = usePackages();
  const list = all && { ...all, owner: onSale(all.owner), broker: onSale(all.broker), builder: onSale(all.builder) };   // the admin also gets the ones off sale
  const [buying, setBuying] = useState<CheckoutTarget | null>(null);

  const rate = all?.gstRate || 0;
  const total = (price: number) => (rate && price > 0 ? rupeeText(gstOn(price, rate).total) : '');

  const enquire = (group: string, name: string, price: number) => {
    const text = `Namaste Auricity! Mujhe ${group} "${name}" package (${formatRupees(price)} + GST) lena hai.`;
    window.open(`https://wa.me/${siteWa()}?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer');
  };

  const priceButton = (group: CheckoutTarget['group'], p: CheckoutTarget['pkg']) => {
    const name = p.name, price = p.price, label = group[0].toUpperCase() + group.slice(1);
    return price > 0 && !list?.paymentsEnabled ? (
      <div className="space-y-1.5">
        <button type="button" disabled className="w-full rounded-xl bg-slate-200 text-slate-500 text-[11px] font-black py-2 cursor-not-allowed">
          Online payment abhi available nahi
        </button>
        <button type="button" onClick={() => enquire(label, name, price)} className="w-full rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-black py-2 inline-flex items-center justify-center gap-1 cursor-pointer">
          <MessageSquare className="w-3.5 h-3.5" /> WhatsApp par baat karein
        </button>
      </div>
    ) : price > 0 ? (
      <button type="button" onClick={() => setBuying({ group, pkg: p })} className="w-full rounded-xl bg-[#F2621E] hover:bg-[#d95214] text-white text-[11px] font-black py-2 cursor-pointer">
        {formatRupees(price)} + GST mein lein
      </button>
    ) : (
      <div className="rounded-xl bg-blue-50 text-[#1E4FA8] text-[11px] font-black py-2 text-center">Free</div>
    );
  };

  return (
    <div className="min-h-screen bg-[var(--surface-secondary)] pb-20">
      <div className="bg-gradient-to-r from-[#1E4FA8] via-[#163a7d] to-[#0f2857] text-white py-12 px-4 sm:px-6 lg:px-8 border-b border-blue-900 shadow-md">
        <div className="max-w-7xl mx-auto space-y-4">
          <button onClick={() => setActiveView('home')} className="inline-flex items-center space-x-2 text-xs font-bold text-blue-200 hover:text-white bg-white/10 px-3 py-1.5 rounded-xl cursor-pointer">
            <ArrowLeft className="w-3.5 h-3.5" /><span>Back to Home</span>
          </button>
          <h1 className="text-3xl sm:text-4xl font-black tracking-tight">Listing Packages</h1>
          <p className="text-sm text-blue-100/90 max-w-2xl">Owners, builders aur brokers ke liye Auricity par property aur project list karne ke plans. {rate ? `Price ke upar ${rate}% GST alag se lagega.` : 'Price ke upar GST alag se lagega.'}</p>
        </div>
      </div>

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 space-y-10">
        {!list && <div className="py-16 text-center text-sm font-bold text-[var(--text-secondary)]">Packages load ho rahe hain…</div>}

        {list && !list.paymentsEnabled && (
          <div className="rounded-2xl border border-amber-200 bg-amber-50 text-amber-900 text-xs sm:text-sm font-bold px-4 py-3">{list.paymentNote}</div>
        )}
        {list?.paymentsEnabled && list.paymentTest && (
          <div className="rounded-2xl border border-amber-200 bg-amber-50 text-amber-900 text-xs sm:text-sm font-bold px-4 py-3">TEST MODE: payment ke button abhi sirf admin ko dikhte hain, asli paisa nahi katega.</div>
        )}

        {/* Owners */}
        {list && (
          <section className="space-y-4">
            <h2 className="text-xl font-black text-[var(--text-primary)] inline-flex items-center gap-2"><UserRound className="w-5 h-5 text-[#F2621E]" /> Owner Packages <span className="text-xs font-bold text-[var(--text-secondary)]">(har listing ke liye)</span></h2>
            <div className="grid sm:grid-cols-2 gap-4 max-w-3xl">
              {list.owner.map(p => (
                <div key={p.id} className={`rounded-3xl border bg-[var(--surface)] p-5 space-y-3 ${p.premiumBadge ? 'border-[#F2621E]' : 'border-[var(--border)]'}`}>
                  <div className="flex items-center justify-between">
                    <h3 className="text-lg font-black text-[var(--text-primary)] inline-flex items-center gap-1.5">{p.premiumBadge && <Crown className="w-4 h-4 text-[#F2621E]" />}{p.name}</h3>
                    <span className="text-xl font-black text-[#1E4FA8] text-right"><Price n={p.price} /></span>
                  </div>
                  {p.tag && <Tag text={p.tag} />}
                  <ul className="text-xs space-y-1.5 text-[var(--text-secondary)]">
                    <li className="flex justify-between"><span>Validity</span><b className="text-[var(--text-primary)]">{validityText(p.days)}</b></li>
                    <li className="flex justify-between"><span>Photos</span><b className="text-[var(--text-primary)]">{p.images}</b></li>
                    <li className="flex justify-between items-center"><span>Video / Reel</span>{p.video ? <Check className="w-4 h-4 text-emerald-600" /> : <X className="w-4 h-4 text-slate-300" />}</li>
                    <li className="flex justify-between items-center"><span>Premium badge</span>{p.premiumBadge ? <Check className="w-4 h-4 text-emerald-600" /> : <X className="w-4 h-4 text-slate-300" />}</li>
                    <li className="flex justify-between items-center"><span>WhatsApp enquiry</span>{p.whatsappEnquiry ? <Check className="w-4 h-4 text-emerald-600" /> : <X className="w-4 h-4 text-slate-300" />}</li>
                    <Points lines={p.points} />
                    {total(p.price) && <li className="flex justify-between"><span>Total, {rate}% GST ke saath</span><b className="text-[var(--text-primary)]">{total(p.price)}</b></li>}
                  </ul>
                  {p.price > 0
                    ? priceButton('owner', p)
                    : <button type="button" onClick={() => setActiveView('post-property')} className="w-full rounded-xl bg-[#1E4FA8] text-white text-[11px] font-black py-2 cursor-pointer">Free property post karein</button>}
                </div>
              ))}
            </div>
          </section>
        )}

        {/* Builders */}
        {list && (
          <section className="space-y-4">
            <h2 className="text-xl font-black text-[var(--text-primary)] inline-flex items-center gap-2"><Building2 className="w-5 h-5 text-[#F2621E]" /> Builder Packages</h2>
            <div className="overflow-x-auto rounded-3xl border border-[var(--border)] bg-[var(--surface)]">
              <table className="w-full text-xs text-center min-w-[640px]">
                <thead>
                  <tr className="border-b border-[var(--border)]">
                    <th className="text-left p-3 text-[var(--text-secondary)] font-bold">Package</th>
                    {list.builder.map(p => (
                      <th key={p.id} className="p-3">
                        <div className="text-sm font-black text-[var(--text-primary)]">{p.name}</div>
                        <div className="text-base font-black text-[#1E4FA8]"><Price n={p.price} /></div>
                        {p.tag && <Tag text={p.tag} />}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-[var(--border)]">
                  {([
                    ['Validity', (p: any) => validityText(p.days)],
                    ['Projects', (p: any) => p.projects],
                    ['Project page', (p: any) => p.projectPage],
                    ['Photos', (p: any) => p.images],
                    ['Video', (p: any) => p.video],
                    ['Reel', (p: any) => p.reel],
                    ['Brochure', (p: any) => p.brochure],
                    ['Featured', (p: any) => p.featured],
                    ['Homepage banner', (p: any) => (p.homepageBannerDays > 0 ? `${p.homepageBannerDays} days` : false)],
                    ['Social media (per project)', (p: any) => (p.socialPostsPerMonth > 0 ? `${p.socialPostsPerMonth} post / month` : false)],
                    ['Enquiry dashboard', (p: any) => p.enquiryDashboard],
                  ] as [string, (p: any) => any][]).map(([label, val]) => (
                    <tr key={label}>
                      <td className="text-left p-3 font-semibold text-[var(--text-secondary)]">{label}</td>
                      {list.builder.map(p => <td key={p.id} className="p-3">{cell(val(p))}</td>)}
                    </tr>
                  ))}
                  {list.builder.some(p => p.points.length > 0) && (
                    <tr>
                      <td className="text-left p-3 font-semibold text-[var(--text-secondary)]">Aur bhi</td>
                      {list.builder.map(p => <td key={p.id} className="p-3 align-top">{p.points.length ? p.points.map(t => <div key={t} className="font-bold text-[var(--text-primary)]">{t}</div>) : <No />}</td>)}
                    </tr>
                  )}
                  {rate > 0 && (
                    <tr>
                      <td className="text-left p-3 font-semibold text-[var(--text-secondary)]">Total, {rate}% GST ke saath</td>
                      {list.builder.map(p => <td key={p.id} className="p-3">{cell(total(p.price) || '₹0')}</td>)}
                    </tr>
                  )}
                  <tr>
                    <td className="text-left p-3 font-semibold text-[var(--text-secondary)]">Fee</td>
                    {list.builder.map(p => <td key={p.id} className="p-3 min-w-[120px]">{priceButton('builder', p)}</td>)}
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        )}

        {/* Brokers */}
        {list && (
          <section className="space-y-4">
            <h2 className="text-xl font-black text-[var(--text-primary)] inline-flex items-center gap-2"><Briefcase className="w-5 h-5 text-[#F2621E]" /> Broker Packages</h2>
            <div className="grid sm:grid-cols-3 gap-4">
              {list.broker.map(p => (
                <div key={p.id} className={`rounded-3xl border bg-[var(--surface)] p-5 space-y-3 ${p.verifiedBadge ? 'border-[#F2621E]' : 'border-[var(--border)]'}`}>
                  <div className="flex items-center justify-between">
                    <h3 className="text-lg font-black text-[var(--text-primary)]">{p.name}</h3>
                    <span className="text-xl font-black text-[#1E4FA8] text-right"><Price n={p.price} /></span>
                  </div>
                  {p.tag && <Tag text={p.tag} />}
                  <ul className="text-xs space-y-1.5 text-[var(--text-secondary)]">
                    <li className="flex justify-between"><span>Validity</span><b className="text-[var(--text-primary)]">{validityText(p.days)}</b></li>
                    <li className="flex justify-between"><span>Active listings</span><b className="text-[var(--text-primary)]">{p.listings}</b></li>
                    <li className="flex justify-between"><span>Photos per property</span><b className="text-[var(--text-primary)]">{p.images}</b></li>
                    <li className="flex justify-between"><span>Featured listings</span><b className="text-[var(--text-primary)]">{p.featured || '—'}</b></li>
                    <li className="flex justify-between gap-2"><span>Profile</span><b className="text-[var(--text-primary)] text-right">{p.profile}</b></li>
                    <li className="flex justify-between gap-2"><span>Enquiry</span><b className="text-[var(--text-primary)] text-right">{p.enquiry}</b></li>
                    <li className="flex justify-between items-center"><span>Reels / Videos</span>{p.video ? <Check className="w-4 h-4 text-emerald-600" /> : <X className="w-4 h-4 text-slate-300" />}</li>
                    {(p.leadHistory || p.performanceReport) && <li className="flex justify-between"><span>{[p.leadHistory && 'Lead history', p.performanceReport && 'performance report'].filter(Boolean).join(', ').replace(/^p/, 'P')}</span><Check className="w-4 h-4 text-emerald-600" /></li>}
                    <Points lines={p.points} />
                    {total(p.price) && <li className="flex justify-between"><span>Total, {rate}% GST ke saath</span><b className="text-[var(--text-primary)]">{total(p.price)}</b></li>}
                  </ul>
                  {p.price > 0
                    ? priceButton('broker', p)
                    : <button type="button" onClick={() => setActiveView('broker-register')} className="w-full rounded-xl bg-[#1E4FA8] text-white text-[11px] font-black py-2 cursor-pointer">Free broker register karein</button>}
                </div>
              ))}
            </div>
          </section>
        )}
      </div>
      {buying && <PackageCheckout target={buying} onClose={() => setBuying(null)} />}
    </div>
  );
};
