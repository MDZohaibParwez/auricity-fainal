import React from 'react';
import { useApp } from '../../context/AppContext';
import { INITIAL_CMS_PAGES } from '../../data/cmsInitialData';
import { Scale, ShieldCheck } from 'lucide-react';

/**
 * Legal / Refund & Privacy Policy page. Everything shown here comes from
 * Admin → Pages Content → "Legal & MahaRERA", so admin edits show up live.
 * (Before this, the /legal link wrongly showed the About Us page.)
 */
export const LegalPageView: React.FC = () => {
  const { cmsPages } = useApp();
  const page: any = cmsPages?.legal || INITIAL_CMS_PAGES.legal;
  // Saved sections win; new default sections (Privacy, Refund, Terms) are added if missing.
  const sections: Record<string, any> = { ...(INITIAL_CMS_PAGES.legal?.sections || {}), ...(page?.sections || {}) };
  const header = sections.header || {};
  // A section shows only once it has text, so empty policies never appear half-done.
  const rest = Object.values(sections).filter((s: any) => s && s.id !== 'header'
    && (String(s.bodyText || '').trim() || (Array.isArray(s.items) && s.items.length)));

  return (
    <div className="min-h-screen bg-[#FAF6EF] text-slate-900">
      <div className="max-w-4xl mx-auto px-4 sm:px-6 py-10 sm:py-16 space-y-8">
        <header className="text-center space-y-3">
          {header.badge && (
            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-[#1E4FA8] text-xs font-black uppercase tracking-wider border border-blue-100">
              <ShieldCheck className="w-3.5 h-3.5 text-[#F2621E]" /> {header.badge}
            </span>
          )}
          <h1 className="text-3xl sm:text-5xl font-black tracking-tight font-display">
            {header.heading || page?.title || 'Legal & Policies'}
          </h1>
          {header.subheading && (
            <p className="text-base sm:text-lg text-slate-600 max-w-2xl mx-auto leading-relaxed">{header.subheading}</p>
          )}
        </header>

        <div className="space-y-5">
          {rest.map((sec: any) => (
            <section key={sec.id} className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-3">
              <h2 className="text-xl sm:text-2xl font-black flex items-center gap-2">
                <Scale className="w-5 h-5 text-[#F2621E] shrink-0" /> {sec.heading || sec.name}
              </h2>
              {sec.subheading && <p className="text-sm font-bold text-slate-500">{sec.subheading}</p>}
              {sec.bodyText && (
                <div className="space-y-3 text-sm sm:text-base text-slate-700 leading-relaxed">
                  {String(sec.bodyText).split(/\n{2,}/).map((para: string, i: number) => (
                    <p key={i} className="whitespace-pre-line">{para}</p>
                  ))}
                </div>
              )}
              {Array.isArray(sec.items) && sec.items.length > 0 && (
                <ul className="list-disc pl-5 space-y-1 text-sm text-slate-700">
                  {sec.items.map((it: any, i: number) => (
                    <li key={i}>{typeof it === 'string' ? it : (it.title || it.label || it.text || '')}{it?.description ? ` — ${it.description}` : ''}</li>
                  ))}
                </ul>
              )}
            </section>
          ))}
        </div>

        <p className="text-center text-xs text-slate-400">Last updated: {page?.lastUpdated || ''}</p>
      </div>
    </div>
  );
};
