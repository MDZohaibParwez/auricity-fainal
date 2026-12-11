import React, { useMemo } from 'react';
import { ArrowRight, Building2, CalendarCheck, Home, Users } from 'lucide-react';
import { normalizeListingType } from '../../utils/propertyUtils';

type Tab = 'properties' | 'leads' | 'bookings' | 'projects';

interface Props {
  properties: any[];
  leads: any[];
  bookings: any[];
  projects: any[];
  onOpen: (tab: Tab) => void;
}

const DAYS = 14;

/** Counts per day for the last DAYS days (oldest first). */
const dailyCounts = (items: any[], field = 'createdAt') => {
  const start = new Date();
  start.setHours(0, 0, 0, 0);
  start.setDate(start.getDate() - (DAYS - 1));
  const counts = Array(DAYS).fill(0);
  for (const it of items) {
    const t = new Date(it?.[field] || '').getTime();
    if (!Number.isFinite(t)) continue;
    const idx = Math.floor((t - start.getTime()) / 86400000);
    if (idx >= 0 && idx < DAYS) counts[idx]++;
  }
  return counts;
};

const groupCount = (items: any[], key: (x: any) => string) => {
  const m = new Map<string, number>();
  for (const it of items) {
    const k = key(it) || 'Other';
    m.set(k, (m.get(k) || 0) + 1);
  }
  return [...m.entries()].sort((a, b) => b[1] - a[1]);
};

const pretty = (s: string) =>
  String(s || 'Other').replace(/[_-]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

/** Small 14-day bar chart. */
const TrendBars: React.FC<{ data: number[]; color: string; label: string }> = ({ data, color, label }) => {
  const max = Math.max(1, ...data);
  const w = 280, h = 64, gap = 4;
  const bw = (w - gap * (data.length - 1)) / data.length;
  const total = data.reduce((a, b) => a + b, 0);
  return (
    <div className="space-y-1">
      <div className="flex items-center justify-between text-[10px] font-bold text-slate-400 uppercase tracking-wider">
        <span>{label}</span>
        <span className="text-slate-600">{total} in {DAYS} days</span>
      </div>
      <svg viewBox={`0 0 ${w} ${h}`} className="w-full h-16" role="img" aria-label={`${label}: ${total} in last ${DAYS} days`}>
        {data.map((v, i) => {
          const bh = v === 0 ? 2 : Math.max(4, (v / max) * (h - 4));
          return (
            <rect key={i} x={i * (bw + gap)} y={h - bh} width={bw} height={bh} rx={2}
              fill={v === 0 ? '#E2E8F0' : color}>
              <title>{`${new Date(Date.now() - (DAYS - 1 - i) * 86400000).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}: ${v}`}</title>
            </rect>
          );
        })}
      </svg>
      <div className="flex justify-between text-[9px] font-semibold text-slate-400">
        <span>{DAYS} days ago</span><span>Today</span>
      </div>
    </div>
  );
};

/** Horizontal share bars for a breakdown. */
const Breakdown: React.FC<{ rows: [string, number][]; colors: string[] }> = ({ rows, colors }) => {
  const total = rows.reduce((a, [, n]) => a + n, 0);
  if (!total) return <p className="text-xs text-slate-400 font-semibold">Abhi koi data nahi hai.</p>;
  return (
    <div className="space-y-2">
      <div className="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
        {rows.map(([k, n], i) => (
          <div key={k} style={{ width: `${(n / total) * 100}%`, background: colors[i % colors.length] }} title={`${pretty(k)}: ${n}`} />
        ))}
      </div>
      <div className="grid grid-cols-2 gap-x-3 gap-y-1">
        {rows.slice(0, 6).map(([k, n], i) => (
          <div key={k} className="flex items-center justify-between gap-2 text-[11px]">
            <span className="flex items-center gap-1.5 min-w-0 text-slate-600 font-semibold">
              <span className="h-2 w-2 rounded-full shrink-0" style={{ background: colors[i % colors.length] }} />
              <span className="truncate">{pretty(k)}</span>
            </span>
            <span className="font-black text-slate-900">{n}</span>
          </div>
        ))}
      </div>
    </div>
  );
};

const Card: React.FC<{
  title: string; value: number; sub: string; subTone: string; icon: React.ReactNode; accent: string;
  onOpen: () => void; cta: string; children: React.ReactNode;
}> = ({ title, value, sub, subTone, icon, accent, onOpen, cta, children }) => (
  <div className="bg-white rounded-3xl border border-slate-200 shadow-sm p-5 flex flex-col gap-4 hover:shadow-md transition-shadow">
    <div className="flex items-start justify-between gap-3">
      <div>
        <span className="text-[10px] font-black uppercase text-slate-400 tracking-wider">{title}</span>
        <p className="text-3xl font-black" style={{ color: accent }}>{value}</p>
        <span className={`text-[11px] font-bold ${subTone}`}>{sub}</span>
      </div>
      <div className="h-10 w-10 rounded-2xl flex items-center justify-center text-white shrink-0" style={{ background: accent }}>
        {icon}
      </div>
    </div>
    {children}
    <button onClick={onOpen} className="mt-auto inline-flex items-center gap-1 text-xs font-black text-[#1E4FA8] hover:text-[#F2621E] self-start cursor-pointer">
      {cta} <ArrowRight className="w-3.5 h-3.5" />
    </button>
  </div>
);

const PALETTE = ['#1E4FA8', '#F2621E', '#10B981', '#8B5CF6', '#F59E0B', '#64748B'];

export const AdminAnalyticsCards: React.FC<Props> = ({ properties, leads, bookings, projects, onOpen }) => {
  const stats = useMemo(() => {
    const pending = properties.filter(p => p.approvalStatus === 'pending').length;
    const verified = properties.filter(p => p.verified).length;
    const newLeads = leads.filter(l => l.status === 'new').length;
    const openBookings = bookings.filter(b => b.status === 'New' || b.status === 'In_Progress').length;
    return {
      pending, verified, newLeads, openBookings,
      propTrend: dailyCounts(properties),
      leadTrend: dailyCounts(leads),
      bookingTrend: dailyCounts(bookings),
      propByType: groupCount(properties, p => {
        const t = normalizeListingType(p.listingType);
        return t === 'sale' ? 'Sale' : t === 'rent' ? 'Rent' : t === 'pg' ? 'PG' : pretty(p.category || t || 'Other');
      }),
      leadByStatus: groupCount(leads, l => l.status),
      bookingByService: groupCount(bookings, b => b.serviceTitle || b.status),
      projectByStatus: groupCount(projects, p => p.status),
    };
  }, [properties, leads, bookings, projects]);

  return (
    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Card
        title="Total Properties" value={properties.length}
        sub={stats.pending > 0 ? `${stats.pending} approval ke liye pending` : `${stats.verified} verified`}
        subTone={stats.pending > 0 ? 'text-amber-600' : 'text-emerald-600'}
        icon={<Home className="w-5 h-5" />} accent="#1E4FA8"
        onOpen={() => onOpen('properties')} cta="Properties manage karein"
      >
        <Breakdown rows={stats.propByType} colors={PALETTE} />
        <TrendBars data={stats.propTrend} color="#1E4FA8" label="Naye listings" />
      </Card>

      <Card
        title="Inquiry Leads" value={leads.length}
        sub={`${stats.newLeads} naye leads, abhi contact baaki`}
        subTone={stats.newLeads > 0 ? 'text-amber-600' : 'text-slate-500'}
        icon={<Users className="w-5 h-5" />} accent="#F2621E"
        onOpen={() => onOpen('leads')} cta="Saare leads dekhein"
      >
        <Breakdown rows={stats.leadByStatus} colors={['#F59E0B', '#1E4FA8', '#8B5CF6', '#10B981', '#94A3B8']} />
        <TrendBars data={stats.leadTrend} color="#F2621E" label="Naye leads" />
      </Card>

      <Card
        title="Doorstep Orders" value={bookings.length}
        sub={`${stats.openBookings} order abhi open hain`}
        subTone={stats.openBookings > 0 ? 'text-amber-600' : 'text-slate-500'}
        icon={<CalendarCheck className="w-5 h-5" />} accent="#10B981"
        onOpen={() => onOpen('bookings')} cta="Bookings dekhein"
      >
        <Breakdown rows={stats.bookingByService} colors={PALETTE} />
        <TrendBars data={stats.bookingTrend} color="#10B981" label="Naye orders" />
      </Card>

      <Card
        title="Mega Projects" value={projects.length}
        sub="Status ke hisaab se projects"
        subTone="text-slate-500"
        icon={<Building2 className="w-5 h-5" />} accent="#6366F1"
        onOpen={() => onOpen('projects')} cta="Projects manage karein"
      >
        <Breakdown rows={stats.projectByStatus} colors={['#6366F1', '#10B981', '#F59E0B', '#F2621E', '#94A3B8']} />
      </Card>
    </div>
  );
};
