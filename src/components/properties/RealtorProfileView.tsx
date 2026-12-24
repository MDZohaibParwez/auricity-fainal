import React, { useEffect, useMemo, useState } from 'react';
import { useApp } from '../../context/AppContext';
import { PropertyCard } from './PropertyCard';
import {
  findRealtorByKey,
  realtorKeyFromPath,
  realtorProfileUrl,
  REALTOR_ROUTE_EVENT,
} from '../../utils/realtorProfile';

// Text the old broker approval put on every profile; never written by the broker.
const DEFAULT_FILLER_TAGLINE = 'MahaRERA Registered Real Estate Consultant';
import {
  ArrowLeft,
  Award,
  Briefcase,
  Building2,
  CheckCircle2,
  Copy,
  Download,
  Facebook,
  Instagram,
  Linkedin,
  MapPin,
  MessageSquare,
  PhoneCall,
  Share2,
  ShieldCheck,
  Star,
  Youtube,
} from 'lucide-react';

const digits = (s?: string) => String(s || '').replace(/\D/g, '');
const waNumber = (s?: string) => {
  const d = digits(s);
  return d.length === 10 ? `91${d}` : d;
};

/**
 * Public broker profile ("digital business card / mini website").
 * URL: /realtors/<name-slug> — the broker can share it with anyone, and it
 * shows their profile details and the properties they have listed.
 */
export const RealtorProfileView: React.FC = () => {
  const { realtors, allProperties, setActiveView, showToast, navigateToPropertyDetail } = useApp();
  const [key, setKey] = useState<string | null>(() => realtorKeyFromPath());

  useEffect(() => {
    const sync = () => setKey(realtorKeyFromPath());
    window.addEventListener('popstate', sync);
    window.addEventListener(REALTOR_ROUTE_EVENT, sync);
    return () => {
      window.removeEventListener('popstate', sync);
      window.removeEventListener(REALTOR_ROUTE_EVENT, sync);
    };
  }, []);

  const publicRealtors = useMemo(
    () => realtors.filter(r => !['rejected', 'suspended'].includes(String(r.status || '').toLowerCase())),
    [realtors],
  );
  const realtor = key ? findRealtorByKey(key, publicRealtors) : undefined;

  const listings = useMemo(() => {
    if (!realtor) return [];
    return allProperties.filter(p =>
      (p.brokerId === realtor.id || p.listedBy?.id === realtor.id)
      && p.approvalStatus !== 'pending' && p.approvalStatus !== 'rejected'
      && p.published !== false && p.status !== 'Draft' && p.status !== 'Rejected',
    );
  }, [allProperties, realtor]);

  useEffect(() => {
    if (realtor) document.title = `${realtor.name} — ${realtor.agencyName || 'Verified Realtor'} | Auricity`;
    return () => { document.title = 'Auricity'; };
  }, [realtor]);

  if (!realtor) {
    return (
      <div className="min-h-[60vh] flex items-center justify-center px-4 py-16 bg-slate-50">
        <div className="max-w-md w-full text-center space-y-4 bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 shadow-sm">
          <Building2 className="w-12 h-12 mx-auto text-slate-300" />
          <h1 className="text-xl font-black text-[var(--text-primary)]">Broker profile not found</h1>
          <p className="text-sm text-[var(--text-secondary)]">This link may be old, or the broker is no longer listed on Auricity.</p>
          <button
            onClick={() => setActiveView('realtors')}
            className="inline-flex items-center gap-2 bg-[#1E4FA8] text-white text-sm font-black px-5 py-2.5 rounded-xl cursor-pointer"
          >
            <ArrowLeft className="w-4 h-4" /> See all Realtors
          </button>
        </div>
      </div>
    );
  }

  const url = realtorProfileUrl(realtor, publicRealtors);
  const phone = realtor.phone;
  const wa = waNumber(realtor.whatsapp || realtor.phone);
  const verified = realtor.verifiedBadge || ['verified', 'approved'].includes(String(realtor.kycStatus || '').toLowerCase());
  const areas = (realtor.areasCovered?.length ? realtor.areasCovered : realtor.operatingTerritories) || [];
  const services = realtor.websiteConfig?.servicesOffered || realtor.specialties || [];
  const about = realtor.websiteConfig?.aboutText || realtor.bio;
  const socials = [
    ['Facebook', realtor.websiteConfig?.facebook, Facebook],
    ['Instagram', realtor.websiteConfig?.instagram, Instagram],
    ['YouTube', realtor.websiteConfig?.youtube, Youtube],
    ['LinkedIn', realtor.websiteConfig?.linkedin, Linkedin],
  ].filter(([, href]) => !!href) as [string, string, typeof Facebook][];

  const share = async () => {
    const text = `${realtor.name} — ${realtor.agencyName}. Verified realtor on Auricity:`;
    try {
      if (navigator.share) {
        await navigator.share({ title: realtor.name, text, url });
        return;
      }
    } catch { /* user closed the share sheet */ return; }
    copy();
  };

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      showToast('Profile link copied', 'success');
    } catch {
      window.prompt('Copy this profile link:', url);
    }
  };

  const saveContact = () => {
    const vcard = [
      'BEGIN:VCARD', 'VERSION:3.0',
      `FN:${realtor.name}`,
      `ORG:${realtor.agencyName || ''}`,
      phone ? `TEL;TYPE=CELL:${phone}` : '',
      realtor.email ? `EMAIL:${realtor.email}` : '',
      `URL:${url}`,
      'END:VCARD',
    ].filter(Boolean).join('\n');
    const blob = new Blob([vcard], { type: 'text/vcard' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${realtor.name.replace(/[^a-z0-9]+/gi, '_')}.vcf`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  };

  const actionBtn = 'flex flex-col items-center justify-center gap-1 rounded-2xl py-3 text-xs font-black transition-all active:scale-95 cursor-pointer';

  return (
    <div className="min-h-screen bg-slate-50 pb-16">
      {/* Cover */}
      <div className="h-32 sm:h-44 bg-gradient-to-br from-[#102B59] via-[#1E4FA8] to-[#F2621E]" />

      <div className="max-w-5xl mx-auto px-4 sm:px-6 -mt-20 sm:-mt-24 space-y-6">
        <button
          onClick={() => setActiveView('realtors')}
          className="inline-flex items-center gap-1.5 text-xs font-bold text-white/90 hover:text-white cursor-pointer"
        >
          <ArrowLeft className="w-4 h-4" /> All Realtors
        </button>

        {/* Business card */}
        <div className="bg-[var(--surface)] border border-[var(--border)] rounded-3xl shadow-xl p-5 sm:p-8">
          <div className="flex flex-col sm:flex-row items-center sm:items-start gap-5 text-center sm:text-left">
            <img loading="lazy" decoding="async"
              src={realtor.avatar || '/images/vinod_sonawane.png'}
              alt={realtor.name}
              className="w-28 h-28 sm:w-32 sm:h-32 rounded-3xl object-cover border-4 border-white shadow-lg bg-slate-100 shrink-0"
              referrerPolicy="no-referrer"
            />
            <div className="flex-1 min-w-0 space-y-2">
              <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                <h1 className="text-2xl sm:text-3xl font-black text-[var(--text-primary)] tracking-tight">{realtor.name}</h1>
                {verified && (
                  <span className="inline-flex items-center gap-1 bg-[#F2621E] text-white text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full">
                    <ShieldCheck className="w-3 h-3" /> Verified
                  </span>
                )}
              </div>
              <p className="text-sm font-bold text-[#1E4FA8]">{realtor.agencyName}</p>
              {realtor.websiteConfig?.tagline && realtor.websiteConfig.tagline !== DEFAULT_FILLER_TAGLINE && (
                <p className="text-sm text-[var(--text-secondary)]">{realtor.websiteConfig.tagline}</p>
              )}
              <div className="flex flex-wrap items-center justify-center sm:justify-start gap-x-4 gap-y-1 text-xs font-semibold text-[var(--text-secondary)]">
                {Number(realtor.rating) > 0 && (
                  <span className="inline-flex items-center gap-1">
                    <Star className="w-4 h-4 fill-amber-400 text-amber-400" />
                    <strong className="text-[var(--text-primary)]">{Number(realtor.rating).toFixed(1)}</strong>
                    {Number(realtor.reviewsCount) > 0 && <span>({realtor.reviewsCount} reviews)</span>}
                  </span>
                )}
                {realtor.city && <span className="inline-flex items-center gap-1"><MapPin className="w-3.5 h-3.5 text-[#F2621E]" />{realtor.city}</span>}
              </div>
            </div>
          </div>

          {/* Quick stats: years / deals only when the broker filled them in */}
          {(() => {
            const stats: any[] = [
              ...(Number(realtor.experienceYears) > 0 ? [[Award, `${realtor.experienceYears}+`, 'Years exp.']] : []),
              ...(Number(realtor.totalDeals) > 0 ? [[CheckCircle2, `${realtor.totalDeals}+`, 'Deals closed']] : []),
              [Building2, `${listings.length}`, 'Live listings'],
            ];
            const cols = stats.length === 3 ? 'grid-cols-3' : stats.length === 2 ? 'grid-cols-2' : 'grid-cols-1';
            return (
          <div className={`grid ${cols} gap-2 sm:gap-4 mt-6`}>
            {stats.map(([Icon, value, label]: any) => (
              <div key={label} className="rounded-2xl bg-[var(--surface-secondary)] border border-[var(--border)] p-3 text-center">
                <Icon className="w-4 h-4 mx-auto text-[#1E4FA8]" />
                <div className="text-lg sm:text-xl font-black text-[var(--text-primary)] mt-1">{value}</div>
                <div className="text-[10px] sm:text-xs font-semibold text-[var(--text-secondary)]">{label}</div>
              </div>
            ))}
          </div>
            );
          })()}

          {/* Actions */}
          <div className="grid grid-cols-4 gap-2 sm:gap-3 mt-5">
            {phone && (
              <a href={`tel:${digits(phone)}`} className={`${actionBtn} bg-[#1E4FA8] text-white hover:bg-[#163D85]`}>
                <PhoneCall className="w-5 h-5" /> Call
              </a>
            )}
            {wa && (
              <a
                href={`https://wa.me/${wa}?text=${encodeURIComponent(`Hi ${realtor.name}, I found your profile on Auricity: ${url}`)}`}
                target="_blank" rel="noopener noreferrer"
                className={`${actionBtn} bg-emerald-600 text-white hover:bg-emerald-700`}
              >
                <MessageSquare className="w-5 h-5" /> WhatsApp
              </a>
            )}
            <button onClick={share} className={`${actionBtn} bg-[#F2621E] text-white hover:bg-[#d95213]`}>
              <Share2 className="w-5 h-5" /> Share
            </button>
            <button onClick={saveContact} className={`${actionBtn} bg-[var(--surface-secondary)] text-[var(--text-primary)] border border-[var(--border)] hover:border-[#1E4FA8]/40`}>
              <Download className="w-5 h-5" /> Save
            </button>
          </div>

          {/* Shareable link */}
          <div className="mt-4 flex items-center gap-2 rounded-2xl border border-dashed border-[#1E4FA8]/30 bg-blue-50/50 px-3 py-2">
            <span className="flex-1 min-w-0 truncate text-xs font-semibold text-[#1E4FA8]">{url}</span>
            <button onClick={copy} className="inline-flex items-center gap-1 text-xs font-black text-[#1E4FA8] hover:text-[#F2621E] cursor-pointer shrink-0">
              <Copy className="w-3.5 h-3.5" /> Copy link
            </button>
          </div>
        </div>

        {/* About + areas + services */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <div className="lg:col-span-2 bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-5 sm:p-6 space-y-3">
            <h2 className="text-lg font-black text-[var(--text-primary)]">About</h2>
            <p className="text-sm leading-relaxed text-[var(--text-secondary)] whitespace-pre-line">{about || 'Verified Auricity partner broker.'}</p>
            {socials.length > 0 && (
              <div className="flex items-center gap-2 pt-2">
                {socials.map(([label, href, Icon]) => (
                  <a key={label} href={href} target="_blank" rel="noopener noreferrer" aria-label={label}
                    className="h-9 w-9 flex items-center justify-center rounded-full bg-[var(--surface-secondary)] border border-[var(--border)] text-[#1E4FA8] hover:bg-[#1E4FA8] hover:text-white transition-colors">
                    <Icon className="w-4 h-4" />
                  </a>
                ))}
              </div>
            )}
          </div>
          <div className="bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-5 sm:p-6 space-y-4">
            {areas.length > 0 && (
              <div className="space-y-2">
                <h3 className="text-sm font-black text-[var(--text-primary)] flex items-center gap-1.5"><MapPin className="w-4 h-4 text-[#F2621E]" /> Areas served</h3>
                <div className="flex flex-wrap gap-1.5">
                  {areas.map(a => <span key={a} className="text-xs font-bold bg-blue-50 text-[#1E4FA8] border border-[#1E4FA8]/15 px-2 py-1 rounded-lg">{a}</span>)}
                </div>
              </div>
            )}
            {services.length > 0 && (
              <div className="space-y-2">
                <h3 className="text-sm font-black text-[var(--text-primary)] flex items-center gap-1.5"><Briefcase className="w-4 h-4 text-[#F2621E]" /> Services</h3>
                <ul className="space-y-1.5">
                  {services.map(s => (
                    <li key={s} className="flex gap-2 text-sm text-[var(--text-secondary)]"><CheckCircle2 className="w-4 h-4 shrink-0 text-emerald-600 mt-0.5" />{s}</li>
                  ))}
                </ul>
              </div>
            )}
          </div>
        </div>

        {/* Listed properties */}
        <div className="space-y-3">
          <h2 className="text-lg sm:text-xl font-black text-[var(--text-primary)]">
            Properties listed by {realtor.name.split(' ')[0]} <span className="text-[var(--text-secondary)] font-bold">({listings.length})</span>
          </h2>
          {listings.length === 0 ? (
            <div className="bg-[var(--surface)] border border-[var(--border)] rounded-3xl p-8 text-center text-sm text-[var(--text-secondary)]">
              No live listings right now. Call or WhatsApp {realtor.name.split(' ')[0]} for current options.
            </div>
          ) : (
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
              {listings.map(p => <PropertyCard key={p.id} property={p} onSelect={() => navigateToPropertyDetail(p.id)} />)}
            </div>
          )}
        </div>

        <p className="text-center text-xs text-[var(--text-secondary)] pt-4">
          Verified broker profile on <button onClick={() => setActiveView('home')} className="font-black text-[#1E4FA8] cursor-pointer">Auricity</button> · 0% Brokerage | 100% Trust
        </p>
      </div>
    </div>
  );
};
