import { siteTel, sitePhone } from '../../utils/siteContact';
import React from 'react';
import { useApp } from '../../context/AppContext';
import { AuricityLogo } from '../common/AuricityLogo';
import { POLICIES, POLICY_KEYS, policyView } from '../../data/policies';
import {
  MapPin,
  PhoneCall,
  Mail,
  Facebook,
  Instagram,
  Youtube,
  ShieldCheck,
  Lock,
  ArrowUp,
  CreditCard,
  Download,
} from 'lucide-react';

interface FooterProps {
  onOpenIconModal?: () => void;
}

/**
 * V11 compact footer: keeps the important trust/contact/navigation information
 * while removing the large inline inquiry form and excessive vertical spacing.
 */
export const Footer: React.FC<FooterProps> = () => {
  const { setActiveView, navigationConfig } = useApp();

  const scrollToTop = () => {
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    document.documentElement.scrollTop = 0;
    document.body.scrollTop = 0;
  };

  const corporateLinks = (navigationConfig?.footerCorporateLinks || [
    { id: 'corp-1', label: 'About Us', viewOrUrl: 'about' },
    { id: 'corp-2', label: 'Home', viewOrUrl: 'home' },
    { id: 'corp-3', label: 'Projects', viewOrUrl: 'projects' },
    { id: 'corp-4', label: 'Blog & News', viewOrUrl: 'blogs' },
    { id: 'corp-5', label: 'Contact Us', viewOrUrl: 'contact' },
    { id: 'corp-6', label: 'Refund & Privacy Policy', viewOrUrl: 'legal' },
    { id: 'corp-7', label: 'Become a Broker', viewOrUrl: 'broker-landing' },
    { id: 'corp-8', label: 'Service Provider Registration', viewOrUrl: 'service-provider-register' },
    { id: 'corp-9', label: 'Affiliate Partner Program', viewOrUrl: 'affiliate-landing' },
  ]).map(link => /contact\s*us/i.test(link.label) ? { ...link, viewOrUrl: 'contact' } : link);

  const handleLinkClick = (viewOrUrl: string) => {
    const value = String(viewOrUrl || '');
    const normalized = value.toLowerCase().replace(/[^a-z]/g, '');
    if (normalized === 'contactus' || normalized === 'contact') {
      setActiveView('contact');
    } else if (value.startsWith('http')) {
      window.open(value, '_blank', 'noopener,noreferrer');
    } else {
      setActiveView(value);
    }
    scrollToTop();
  };

  // Only real links set in Admin → Platform Master Settings → Social Media Links.
  const socialLinks = ([
    ['Facebook', navigationConfig?.socialLinks?.facebook, Facebook],
    ['Instagram', navigationConfig?.socialLinks?.instagram, Instagram],
    ['YouTube', navigationConfig?.socialLinks?.youtube, Youtube],
  ] as const).filter(([, href]) => !!String(href || '').trim()) as unknown as [string, string, typeof Facebook][];

  return (
    <footer className="bg-[#0F172A] text-slate-300 border-t border-slate-800 pb-20 sm:pb-6">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6">
        {/* Compact primary footer */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1.35fr_1fr_1fr] gap-4 lg:gap-7">
          {/* Brand */}
          <div className="min-w-0">
            <AuricityLogo variant="full" theme="dark" size="md" className="h-12 w-56 max-w-full" />
            <p className="mt-2 max-w-md text-sm leading-relaxed text-slate-300">
              {navigationConfig?.footerTagline || "Chhatrapati Sambhajinagar's direct real estate portal & verified service ecosystem with 0% Brokerage."}
            </p>
            <div className="mt-3 flex flex-wrap gap-1.5">
              <span className="rounded-full border border-emerald-800/60 bg-emerald-950/40 px-2.5 py-1 text-xs font-bold text-emerald-300">0% Brokerage</span>
              <span className="rounded-full border border-blue-800/60 bg-blue-950/40 px-2.5 py-1 text-xs font-bold text-blue-300">Direct Owner Deals</span>
            </div>
          </div>

          {/* Links */}
          <div>
            <h4 className="text-sm font-black uppercase tracking-wider text-amber-400">Quick Links</h4>
            <div className="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
              {corporateLinks.map(link => (
                <button
                  key={link.id}
                  onClick={() => handleLinkClick(link.viewOrUrl)}
                  className="text-left leading-snug text-slate-300 transition-colors hover:text-white"
                >
                  {link.label}
                </button>
              ))}
            </div>
          </div>

          {/* Contact + legal */}
          <div className="min-w-0">
            <h4 className="text-sm font-black uppercase tracking-wider text-amber-400">Contact & Registration</h4>
            <div className="mt-2 space-y-2 text-sm">
              <a className="flex items-center gap-2 text-slate-300 hover:text-white" href={`tel:${siteTel()}`}>
                <PhoneCall className="h-4 w-4 shrink-0 text-[#F2621E]" />
                <span>{sitePhone()}</span>
              </a>
              <a className="flex items-center gap-2 text-slate-300 hover:text-white truncate" href={`mailto:${navigationConfig?.footerEmail || 'support@auricity.com'}`}>
                <Mail className="h-4 w-4 shrink-0 text-[#F2621E]" />
                <span className="truncate">{navigationConfig?.footerEmail || 'support@auricity.com'}</span>
              </a>
              <div className="flex items-start gap-2 text-slate-400 leading-snug">
                <MapPin className="h-4 w-4 shrink-0 text-[#F2621E] mt-0.5" />
                <span className="line-clamp-2">{navigationConfig?.companyAddress || navigationConfig?.footerAddress || 'CIDCO Cannaught Place & Jalna Road, Chhatrapati Sambhajinagar, MH 431005'}</span>
              </div>
            </div>
            <div className="mt-2 grid grid-cols-1 gap-0.5 text-xs text-slate-400">
              <span>CIN: {navigationConfig?.rocCin || 'U70109MH2024PTC418920'}</span>
              <span>PAN: {navigationConfig?.panNo || 'AAACA9812E'}</span>
            </div>
          </div>
        </div>

        {/* Compact utility strip */}
        <div className="mt-6 border-t border-slate-800 pt-4">
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div className={`flex items-center gap-2 ${socialLinks.length ? '' : 'hidden'}`}>
              <span className="text-sm font-bold text-slate-300">Connect</span>
              <div className="flex items-center gap-1.5">
                {socialLinks.map(([label, href, Icon]) => (
                  <a key={label} href={href} target="_blank" rel="noopener noreferrer" aria-label={label}
                    className="flex h-9 w-9 items-center justify-center rounded-full bg-slate-800 text-slate-400 transition-colors hover:bg-slate-700 hover:text-white"
                  >
                    <Icon className="h-4 w-4" />
                  </a>
                ))}
              </div>
            </div>

            <button onClick={scrollToTop} className="inline-flex items-center gap-1 self-start rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-300 hover:text-white sm:self-auto">
              Back to top <ArrowUp className="h-3 w-3" />
            </button>
          </div>
        </div>

        {/* Legal footer */}
        <div className="mt-3 border-t border-slate-800/80 pt-3 text-xs leading-relaxed text-slate-400">
          <p>{navigationConfig?.disclaimerText || 'Disclaimer: Auricity Developers is an authorized direct real estate facilitation and property technology platform. Property and project specifications, plans, prices, and amenities are compiled from verified owners and MahaRERA-registered developers.'}</p>
          <nav aria-label="Policies" className="mt-2 flex flex-wrap gap-x-4 gap-y-1">
            {POLICY_KEYS.map(k => (
              <a key={k} href={POLICIES[k].path} onClick={e => { e.preventDefault(); handleLinkClick(policyView(k)); }} className="font-semibold text-slate-300 underline-offset-2 hover:text-white hover:underline">
                {POLICIES[k].title}
              </a>
            ))}
          </nav>
          <div className="mt-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <span>{navigationConfig?.copyrightText || `© ${new Date().getFullYear()} Auricity. All Rights Reserved.`}</span>
            <span>Chhatrapati Sambhajinagar, MH • 0% Brokerage Direct Deals</span>
          </div>
        </div>
      </div>
    </footer>
  );
};
