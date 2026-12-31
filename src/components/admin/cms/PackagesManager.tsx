import React, { useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, Eye, EyeOff, Pencil, Plus, Save, Trash2, X } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import { authFetch } from '../../../utils/apiStore';
import { formatRupees, gstOn, validityText } from '../../../utils/packages';
import { rupeeText } from '../../../utils/payments';

const box = 'bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm';
const input = 'mt-1 w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:outline-none focus:border-[#1E4FA8] disabled:bg-slate-100 disabled:text-slate-500';
const small = 'inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 disabled:opacity-40';

type Group = 'owner' | 'broker' | 'builder';
type Pkg = { id: string; name: string; price: number; days: number; hidden: boolean; tag: string; points: string[]; holders: number; canDelete: boolean } & Record<string, any>;
type State = Record<Group, Pkg[]> & { paymentNote: string; gstRate: number | null };
/** What is being typed. Numbers stay text until saving, so a field can be emptied while typing. */
type Form = Record<string, any> & { name: string; price: string; count: string; unit: Unit; points: string };

const GROUPS: { id: Group; label: string; per: string }[] = [
  { id: 'owner', label: 'Owner', per: 'har property ke liye' },
  { id: 'broker', label: 'Broker', per: 'broker ke account ke liye' },
  { id: 'builder', label: 'Builder', per: 'projects ke liye' },
];
// n = number, b = yes/no, t = text. The website applies the first list by itself; the second is only shown on the price page.
const LIMITS: Record<Group, [string, 'n' | 'b' | 't', string][]> = {
  owner: [['images', 'n', 'Photos kitni'], ['video', 'b', 'Video / Reel laga sakein'], ['premiumBadge', 'b', 'Property par Premium badge']],
  broker: [['listings', 'n', 'Active listings kitni'], ['images', 'n', 'Har property par photos'], ['featured', 'n', 'Featured listings kitni'], ['video', 'b', 'Video / Reel laga sakein']],
  builder: [['projects', 'n', 'Projects kitne'], ['images', 'n', 'Photos kitni'], ['featured', 'b', 'Project ko Featured dikhana']],
};
const SHOWN: Record<Group, [string, 'n' | 'b' | 't', string][]> = {
  owner: [['whatsappEnquiry', 'b', 'WhatsApp enquiry']],
  broker: [['profile', 't', 'Profile (kya likha dikhe)'], ['enquiry', 't', 'Enquiry (kya likha dikhe)'], ['leadHistory', 'b', 'Lead history'], ['performanceReport', 'b', 'Performance report'], ['verifiedBadge', 'b', 'Card par orange border']],
  builder: [['homepageBannerDays', 'n', 'Homepage banner (din, 0 = nahi)'], ['socialPostsPerMonth', 'n', 'Social media post har mahine (0 = nahi)'], ['projectPage', 'b', 'Project page'], ['video', 'b', 'Video'], ['reel', 'b', 'Reel'], ['brochure', 'b', 'Brochure'], ['enquiryDashboard', 'b', 'Enquiry dashboard']],
};

type Unit = 'din' | 'mahine' | 'saal';
const splitDays = (d: number): { count: string; unit: Unit } =>
  d % 365 === 0 ? { count: String(d / 365), unit: 'saal' } : d > 30 && d % 30 === 0 ? { count: String(d / 30), unit: 'mahine' } : { count: String(d), unit: 'din' };
/** 6 mahine = 180 days, 12 mahine = 1 saal = 365 days. */
const toDays = (count: string, unit: Unit): number => {
  const n = Number(count);
  if (!count.trim() || !Number.isInteger(n) || n < 1) return NaN;
  return unit === 'saal' ? n * 365 : unit === 'mahine' ? Math.floor(n / 12) * 365 + (n % 12) * 30 : n;
};
const isFree = (id: string) => id.endsWith('_free');

/** Admin: every owner, broker and builder package. Change anything, add new ones, take them off sale, set the order. */
export const PackagesManager: React.FC = () => {
  const { showToast } = useApp();
  const [state, setState] = useState<State | null>(null);
  const [failed, setFailed] = useState(false);
  const [group, setGroup] = useState<Group>('owner');
  const [editing, setEditing] = useState<string | null>(null);   // package id, or 'new'
  const [form, setForm] = useState<Form | null>(null);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);

  const call = async (method: string, path: string, body?: unknown): Promise<boolean> => {
    setBusy(true);
    try {
      const r = await authFetch(`/api/packages${path}`, { method, cache: 'no-store', ...(body ? { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {}) });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) { showToast(d.error || 'Save nahi hua.', 'error'); return false; }
      setState(d.value); setNote(d.value.paymentNote);
      if (method !== 'GET') window.dispatchEvent(new CustomEvent('auricity-packages-changed'));
      return true;
    } catch { showToast('Server se connect nahi ho paya.', 'error'); return false; } finally { setBusy(false); }
  };
  useEffect(() => { void call('GET', '/admin').then(ok => setFailed(!ok)); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, []);

  if (!state) return (
    <div className={box}>
      <h2 className="text-2xl font-black text-slate-900">Packages & Price</h2>
      <p className="mt-2 text-sm text-slate-500">{failed ? 'Packages load nahi hue. Internet check karke dobara kholein.' : 'Load ho raha hai…'}</p>
    </div>
  );

  const list = state[group];
  const close = () => { setEditing(null); setForm(null); };
  const open = (p?: Pkg) => {
    const base = p || { ...list.find(x => isFree(x.id))!, name: '', price: 0, days: 180, tag: '', points: [] };
    const nums = Object.fromEntries([...LIMITS[group], ...SHOWN[group]].map(([k, kind]) => [k, kind === 'n' ? String(base[k]) : base[k]]));
    setForm({ ...nums, name: base.name, tag: base.tag, points: base.points.join('\n'), price: p ? String(p.price) : '', ...splitDays(base.days) });
    setEditing(p ? p.id : 'new');
  };

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!form || !editing) return;
    const old = list.find(p => p.id === editing);
    const free = !!old && isFree(old.id);
    const days = toDays(form.count, form.unit);
    if (Number.isNaN(days)) return showToast('Validity poora number mein bharein, jaise 6 mahine.', 'error');
    const next: Record<string, any> = { name: form.name.trim(), days, tag: form.tag.trim(), points: form.points.split('\n').map(t => t.trim()).filter(Boolean) };
    if (!free) next.price = form.price.trim();
    for (const [k] of [...LIMITS[group], ...SHOWN[group]]) next[k] = form[k];
    if (!old) {
      if (!window.confirm(`Naya package "${next.name}" ${formatRupees(Number(next.price) || 0)} + GST, ${validityText(days)} website par lagayein?`)) return;
      if (await call('POST', '', { group, package: next })) { close(); showToast('Naya package lag gaya.', 'success'); }
      return;
    }
    // Only what was changed is sent, so nobody else's change is undone.
    const changed = Object.fromEntries(Object.entries(next).filter(([k, v]) => (Array.isArray(v) ? v.join('\n') !== old[k].join('\n') : String(v) !== String(old[k]))));
    if (!Object.keys(changed).length) return close();
    const big = [
      'price' in changed && `Price: ${formatRupees(old.price)} se ${formatRupees(Number(changed.price) || 0)} (GST alag)`,
      'days' in changed && `Validity: ${validityText(old.days)} se ${validityText(days)}`,
    ].filter(Boolean);
    if (big.length && !window.confirm(`${old.name}\n${big.join('\n')}\n\nWebsite par turant dikhega. Jinke paas ye package pehle se hai unki date nahi badlegi. Save karein?`)) return;
    if (await call('PUT', '', { changes: [{ id: old.id, ...changed }] })) { close(); showToast('Package save ho gaya.', 'success'); }
  };
  const toggle = async (p: Pkg) => {
    if (!p.hidden && !window.confirm(`"${p.name}" ko website se hatayein? Naye log ise nahi le payenge.${p.holders ? ` Jinke paas hai (${p.holders}) unka apni date tak chalta rahega.` : ''}`)) return;
    if (await call('PUT', '', { changes: [{ id: p.id, hidden: !p.hidden }] })) showToast(p.hidden ? 'Package website par wapas aa gaya.' : 'Package website se hat gaya.', 'success');
  };
  const move = (i: number, by: number) => {
    const ids = list.map(p => p.id);
    [ids[i], ids[i + by]] = [ids[i + by], ids[i]];
    void call('PUT', '', { order: { [group]: ids } });
  };
  const remove = async (p: Pkg) => {
    if (window.confirm(`"${p.name}" hamesha ke liye delete karein?`) && await call('DELETE', `/${p.id}`)) { close(); showToast('Package delete ho gaya.', 'success'); }
  };

  const field = ([k, kind, label]: [string, 'n' | 'b' | 't', string]) => kind === 'b' ? (
    <label key={k} className="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-xs font-bold text-slate-700">
      <input type="checkbox" checked={!!form![k]} onChange={e => setForm({ ...form!, [k]: e.target.checked })} /> {label}
    </label>
  ) : (
    <label key={k} className="block text-xs font-bold text-slate-700">{label}
      <input value={form![k]} inputMode={kind === 'n' ? 'numeric' : undefined} maxLength={kind === 'n' ? 5 : 80} onChange={e => setForm({ ...form!, [k]: e.target.value })} className={input} />
    </label>
  );
  const editor = () => {
    const old = list.find(p => p.id === editing);
    const free = !!old && isFree(old.id);
    const days = toDays(form!.count, form!.unit);
    const three = [...LIMITS[group]].sort((a, b) => Number(a[1] === 'b') - Number(b[1] === 'b'));
    return (
      <form onSubmit={save} className="mt-4 space-y-5 rounded-2xl border border-blue-100 bg-blue-50/60 p-4 sm:p-5">
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block text-xs font-bold text-slate-700">Package ka naam
            <input value={form!.name} maxLength={40} required onChange={e => setForm({ ...form!, name: e.target.value })} className={input} />
          </label>
          <label className="block text-xs font-bold text-slate-700">Price ₹ (bina GST ke)
            <input value={form!.price} inputMode="numeric" maxLength={6} required disabled={free} onChange={e => setForm({ ...form!, price: e.target.value.replace(/[^\d]/g, '') })} className={input} />
            {!free && state.gstRate && Number(form!.price) > 0 && <span className="mt-1 block text-[10px] font-medium text-slate-500">{state.gstRate}% GST jodkar customer {rupeeText(gstOn(Number(form!.price), state.gstRate).total)} dega.</span>}
            {free && <span className="mt-1 block text-[10px] font-medium text-slate-500">Free package hamesha free rehta hai, naye log isi se shuru karte hain.</span>}
          </label>
          <div>
            <label className="block text-xs font-bold text-slate-700" htmlFor="pkg-count">Validity</label>
            <div className="flex gap-2">
              <input id="pkg-count" value={form!.count} inputMode="numeric" maxLength={4} required onChange={e => setForm({ ...form!, count: e.target.value.replace(/[^\d]/g, '') })} className={input} />
              <select aria-label="Validity din, mahine ya saal" value={form!.unit} onChange={e => setForm({ ...form!, unit: e.target.value as Unit })} className={input}>
                <option value="din">din</option><option value="mahine">mahine</option><option value="saal">saal</option>
              </select>
            </div>
            {!Number.isNaN(days) && <span className="mt-1 block text-[10px] font-medium text-slate-500">{days} din. Website par "{validityText(days)}" dikhega.</span>}
          </div>
          <label className="block text-xs font-bold text-slate-700">Chhota label (chahein to)
            <input value={form!.tag} maxLength={30} placeholder="jaise Best value" onChange={e => setForm({ ...form!, tag: e.target.value })} className={input} />
          </label>
        </div>
        <div>
          <p className="text-xs font-black text-slate-900">Limit</p>
          <p className="text-[11px] text-slate-500">{group === 'builder' ? 'Projects ki limit website khud lagati hai, photos zyada hone par admin ko batati hai.' : 'Ye website khud lagati hai. Limit kam karne par jinke paas package hai unhe purani limit apni date tak milti rahegi.'}</p>
          <div className="mt-2 grid gap-4 sm:grid-cols-3 sm:items-end">{three.map(field)}</div>
        </div>
        <div>
          <p className="text-xs font-black text-slate-900">Packages page par likha dikhega</p>
          <p className="text-[11px] text-slate-500">Ye sirf dikhta hai. Jo likhein wo suvidha dena aapki team ka kaam hai.</p>
          <div className="mt-2 grid gap-4 sm:grid-cols-3 sm:items-end">{SHOWN[group].map(field)}</div>
          <label className="mt-4 block text-xs font-bold text-slate-700">Aur baatein (har line alag dikhegi)
            <textarea value={form!.points} rows={3} onChange={e => setForm({ ...form!, points: e.target.value })} className={input} />
          </label>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="submit" disabled={busy} className="inline-flex items-center gap-1.5 rounded-xl bg-[#1E4FA8] px-5 py-2.5 text-xs font-black text-white disabled:opacity-50"><Save className="h-4 w-4" /> {old ? 'Save karein' : 'Package banayein'}</button>
          <button type="button" onClick={close} className={small}><X className="h-3.5 w-3.5" /> Cancel</button>
          {old?.canDelete && <button type="button" disabled={busy} onClick={() => void remove(old)} className={`${small} text-red-600`}><Trash2 className="h-3.5 w-3.5" /> Delete</button>}
        </div>
      </form>
    );
  };

  return (
    <div className="space-y-5" id="packages-admin">
      <div className={box}>
        <h2 className="text-2xl font-black text-slate-900">Packages & Price</h2>
        <p className="mt-1 text-xs sm:text-sm text-slate-500">Yahan price, validity aur baaki sab badal sakte hain, naya package bhi jod sakte hain. Badlav website par turant dikhta hai aur naye lene walon par lagta hai. Jinke paas package hai unki date nahi badalti.</p>
        <div className="mt-4 flex flex-wrap gap-2" role="tablist">
          {GROUPS.map(g => (
            <button key={g.id} type="button" role="tab" aria-selected={group === g.id} onClick={() => { setGroup(g.id); close(); }} className={`rounded-xl px-4 py-2.5 text-xs font-black ${group === g.id ? 'bg-[#1E4FA8] text-white' : 'border border-slate-200 bg-white text-slate-700'}`}>
              {g.label} ({state[g.id].length})
            </button>
          ))}
        </div>
      </div>

      <div className={box}>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <h3 className="text-lg font-black text-slate-900">{GROUPS.find(g => g.id === group)!.label} packages <span className="text-xs font-bold text-slate-500">({GROUPS.find(g => g.id === group)!.per})</span></h3>
          <button type="button" disabled={busy || editing === 'new'} onClick={() => open()} className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white disabled:opacity-50"><Plus className="h-4 w-4" /> Naya package</button>
        </div>
        {editing === 'new' && editor()}
        <div className="mt-4 space-y-3">
          {list.map((p, i) => (
            <div key={p.id} data-package={p.id} className={`rounded-2xl border p-4 ${p.hidden ? 'border-slate-200 bg-slate-50' : 'border-slate-200'}`}>
              <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                  <p className="text-sm font-black text-slate-900">{p.name} • {formatRupees(p.price)}{p.price > 0 && ' + GST'} • {validityText(p.days)}
                    {p.tag && <span className="ml-2 rounded-full bg-[#F2621E] px-2 py-0.5 text-[10px] text-white">{p.tag}</span>}
                    {p.hidden && <span className="ml-2 rounded-full border border-slate-300 bg-slate-100 px-2 py-0.5 text-[10px] text-slate-600">Band hai</span>}
                  </p>
                  <p className="text-xs text-slate-500">{p.holders > 0 ? `Abhi ${p.holders} ke paas hai` : 'Abhi kisi ke paas nahi hai'}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2 shrink-0">
                  <button type="button" aria-label={`${p.name} ko upar karein`} disabled={busy || i === 0} onClick={() => move(i, -1)} className={small}><ArrowUp className="h-3.5 w-3.5" /></button>
                  <button type="button" aria-label={`${p.name} ko neeche karein`} disabled={busy || i === list.length - 1} onClick={() => move(i, 1)} className={small}><ArrowDown className="h-3.5 w-3.5" /></button>
                  {!isFree(p.id) && <button type="button" disabled={busy} onClick={() => void toggle(p)} className={small}>{p.hidden ? <><Eye className="h-3.5 w-3.5" /> Chalu karein</> : <><EyeOff className="h-3.5 w-3.5" /> Band karein</>}</button>}
                  <button type="button" disabled={busy} onClick={() => (editing === p.id ? close() : open(p))} className={`${small} text-[#1E4FA8]`}><Pencil className="h-3.5 w-3.5" /> Badlein</button>
                </div>
              </div>
              {editing === p.id && editor()}
            </div>
          ))}
        </div>
        {group === 'broker' && <p className="mt-4 text-[11px] text-slate-500">Refund Policy page par ₹2,999 aur ₹5,999 wale broker package udaharan mein likhe hain. Rate badlein to wo text Pages Content → Legal se alag se badlein.</p>}
      </div>

      <form className={box} onSubmit={e => { e.preventDefault(); void call('PUT', '', { paymentNote: note }).then(ok => ok && showToast('Message save ho gaya.', 'success')); }}>
        <label className="block text-xs font-bold text-slate-700">Online payment band ho tab Packages page par ye message dikhta hai
          <textarea value={note} rows={2} maxLength={300} onChange={e => setNote(e.target.value)} className={input} />
        </label>
        <button type="submit" disabled={busy || note.trim() === state.paymentNote} className={`${small} mt-3`}><Save className="h-3.5 w-3.5" /> Message save karein</button>
      </form>
    </div>
  );
};
