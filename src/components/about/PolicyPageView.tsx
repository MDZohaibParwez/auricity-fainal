import React from 'react';
import { Scale } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { RichText } from '../common/RichText';
import { POLICIES, POLICY_KEYS, PolicyKey, policyView } from '../../data/policies';

/** Privacy Policy, Terms & Conditions, Refund & Cancellation Policy: each on its own address. */
export const PolicyPageView: React.FC<{ policy: PolicyKey }> = ({ policy }) => {
  const { cmsPages, setActiveView } = useApp();
  const p = POLICIES[policy];
  const saved = String((cmsPages?.legal as any)?.sections?.[policy]?.bodyText || '').trim();
  return (
    <div className="min-h-screen bg-[#FAF6EF] text-slate-900">
      <div className="max-w-4xl mx-auto px-4 sm:px-6 py-10 sm:py-16 space-y-8">
        <header className="text-center space-y-3">
          <p className="text-xs font-black uppercase tracking-wider text-[#1E4FA8]">Auricity Developers</p>
          <h1 className="text-3xl sm:text-5xl font-black tracking-tight font-display">{p.title}</h1>
          <p className="text-base sm:text-lg text-slate-600 max-w-2xl mx-auto leading-relaxed">{p.subtitle}</p>
          <p className="text-sm font-bold text-slate-500">Effective date: {p.effectiveDate}</p>
          <p className="text-sm text-slate-500">Website: https://www.auricity.com</p>
        </header>
        <article className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8">
          <RichText text={saved || p.body} className="text-sm sm:text-base text-slate-700 leading-relaxed" />
        </article>
        <nav className="flex flex-wrap justify-center gap-3" aria-label="Policies">
          {POLICY_KEYS.filter(k => k !== policy).map(k => (
            <a key={k} href={POLICIES[k].path} onClick={e => { e.preventDefault(); setActiveView(policyView(k)); }} className="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-[#1E4FA8]">
              <Scale className="w-4 h-4 text-[#F2621E]" /> {POLICIES[k].title}
            </a>
          ))}
        </nav>
      </div>
    </div>
  );
};
