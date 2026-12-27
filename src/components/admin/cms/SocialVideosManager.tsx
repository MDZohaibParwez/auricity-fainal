import React, { useCallback, useEffect, useRef, useState } from 'react';
import { useApp } from '../../../context/AppContext';
import { authFetch, postJson } from '../../../utils/apiStore';
import { Clapperboard, Copy, Download, Loader2, Plus, RefreshCw, Settings2, Smartphone, Trash2, Upload } from 'lucide-react';

const PLATFORMS: Array<[string, string]> = [['facebook', 'Facebook'], ['instagram', 'Instagram'], ['youtube', 'YouTube'], ['google', 'Google Business']];
const DAYS = ['Ravi', 'Som', 'Mangal', 'Budh', 'Guru', 'Shukra', 'Shani'];
const STATUS: Record<string, [string, string]> = {
  collecting: ['Clips baaki hain', 'bg-slate-100 text-slate-700'], queued: ['Editing ki line mein', 'bg-blue-100 text-blue-800'], editing: ['Edit ho raha hai', 'bg-blue-100 text-blue-800'],
  ready: ['Taiyar hai', 'bg-amber-100 text-amber-900'], scheduled: ['Post hoga', 'bg-amber-100 text-amber-900'], posting: ['Post ho raha hai', 'bg-blue-100 text-blue-800'],
  posted: ['Post ho gaya', 'bg-emerald-100 text-emerald-800'], post_failed: ['Post nahi hua', 'bg-red-100 text-red-800'], failed: ['Edit nahi hua', 'bg-red-100 text-red-800'],
};
const when = (iso?: string | null) => (iso ? new Date(iso).toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '');
const api = '/api/social/videos';
const input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#1E4FA8]/40';
const button = 'inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl px-3.5 text-xs font-bold cursor-pointer disabled:opacity-50';

/** Send one file in small pieces, so a weak phone connection only repeats the last piece. */
async function sendClip(id: string, file: File, progress: (p: number) => void) {
  const C = 6 * 1024 * 1024;
  const n = Math.ceil(file.size / C) || 1;
  const upload = [...crypto.getRandomValues(new Uint8Array(12))].map(b => b.toString(16).padStart(2, '0')).join('');
  for (let i = 0; i < n; i++) {
    let sent = false;
    for (let tries = 0; tries < 6 && !sent; tries++) {
      try {
        const at = i * C;
        const r = await authFetch(`${api}/${id}/clips?name=${encodeURIComponent(file.name)}&upload=${upload}&i=${i}&n=${n}&at=${at}`, { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: file.slice(at, at + C) });
        const d = await r.json().catch(() => ({}));
        if (r.ok || (r.status === 409 && d.have > at)) sent = true;
        else if (r.status < 500) throw Object.assign(new Error(d.error || 'Upload nahi hua'), { stop: true });
      } catch (e: any) { if (e?.stop) throw e; }
      if (!sent) await new Promise(r => setTimeout(r, 1500 * (tries + 1)));
    }
    if (!sent) throw new Error('Internet ruk gaya, dobara try karein');
    progress(Math.round(((i + 1) / n) * 100));
  }
}

export const SocialVideosManager: React.FC = () => {
  const { allProperties, projects, showToast } = useApp();
  const [videos, setVideos] = useState<any[] | null>(null);
  const [settings, setSettings] = useState<any>(null);
  const [showSettings, setShowSettings] = useState(false);
  const [listing, setListing] = useState('');
  const [usePhotos, setUsePhotos] = useState(false);
  const [busy, setBusy] = useState('');
  const [failed, setFailed] = useState(false);

  const load = useCallback(async () => {
    try {
      const r = await authFetch(api, { cache: 'no-store' });
      if (!r.ok) throw new Error();
      const d = await r.json();
      setVideos(d.videos); setSettings(d.settings); setFailed(false);
    } catch { setFailed(true); }
  }, []);
  useEffect(() => { load(); const t = setInterval(load, 30000); return () => clearInterval(t); }, [load]);

  const create = async () => {
    setBusy('new');
    const [kind, id] = listing ? [listing.slice(0, 1), listing.slice(2)] : ['', ''];
    const r = await postJson(api, { propertyId: kind === 'p' ? id : '', projectId: kind === 'j' ? id : '', useListingPhotos: Boolean(listing) && usePhotos });
    setBusy('');
    if (!r.ok) return showToast(r.data.error || 'Nahi bana, dobara try karein.', 'error');
    showToast('Naya video bana. Ab clips daaliye.', 'success');
    load();
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-3xl border border-slate-200 p-5 sm:p-6 space-y-4">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2 className="text-lg font-black text-slate-900 flex items-center gap-2"><Clapperboard className="w-5 h-5 text-[#F2621E]" /> Social Videos</h2>
            <p className="text-sm text-slate-600 mt-1">Kachchi clips daaliye. Editing, text, music aur post apne aap.</p>
          </div>
          <div className="flex gap-2 shrink-0">
            <button onClick={load} aria-label="Refresh" className={`${button} border border-slate-200 text-slate-700`}><RefreshCw className="w-4 h-4" /></button>
            <button onClick={() => setShowSettings(v => !v)} aria-label="Settings" className={`${button} border border-slate-200 text-slate-700`}><Settings2 className="w-4 h-4" /></button>
          </div>
        </div>
        {settings && (
          <div className="flex flex-wrap gap-2 text-xs font-bold">
            <span className={`rounded-full px-3 py-1.5 ${settings.workerOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>Editor: {settings.workerOnline ? 'chalu hai' : settings.workerKeySet ? 'jawab nahi de raha' : 'connect karna baaki'}</span>
            <span className={`rounded-full px-3 py-1.5 ${settings.webhookSet ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>Platforms: {settings.webhookSet ? 'connected' : 'connect karna baaki'}</span>
          </div>
        )}
        {showSettings && settings && <SettingsBox settings={settings} onSaved={s => { setSettings(s); setShowSettings(false); }} />}
        <div className="flex flex-col sm:flex-row gap-2 sm:items-center">
          <select value={listing} onChange={e => setListing(e.target.value)} className={input} aria-label="Kis property ka video">
            <option value="">Kisi property ka nahi (general video)</option>
            <optgroup label="Properties">{allProperties.map(p => <option key={p.id} value={`p:${p.id}`}>{p.title} ({p.locality})</option>)}</optgroup>
            <optgroup label="Projects">{projects.map((p: any) => <option key={p.id} value={`j:${p.id}`}>{p.name || p.title}</option>)}</optgroup>
          </select>
          <button onClick={create} disabled={busy === 'new'} className={`${button} bg-[#F2621E] text-white shrink-0`}>{busy === 'new' ? <Loader2 className="w-4 h-4 animate-spin" /> : <Plus className="w-4 h-4" />} Naya video</button>
        </div>
        {listing && <label className="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" checked={usePhotos} onChange={e => setUsePhotos(e.target.checked)} className="w-4 h-4" /> Is property ki photos bhi video mein daalo</label>}
      </div>

      {failed && <p className="rounded-2xl bg-red-50 border border-red-200 p-4 text-sm text-red-800">List nahi aa payi. Internet check karke refresh dabaiye.</p>}
      {videos === null && !failed && <p className="text-sm text-slate-500 p-4">Loading…</p>}
      {videos?.length === 0 && <p className="rounded-2xl bg-white border border-slate-200 p-6 text-sm text-slate-600">Abhi koi video nahi hai. Upar se property chunkar "Naya video" dabaiye.</p>}
      {videos?.map(v => <VideoCard key={v.id} v={v} onChange={load} />)}
    </div>
  );
};

const VideoCard: React.FC<{ v: any; onChange: () => void }> = ({ v, onChange }) => {
  const { showToast } = useApp();
  const picker = useRef<HTMLInputElement>(null);
  const [up, setUp] = useState('');
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [f, setF] = useState({ hook: '', title: '', caption: '' });
  const [link, setLink] = useState('');
  const [label, color] = STATUS[v.status] || [v.status, 'bg-slate-100 text-slate-700'];
  const locked = ['editing', 'posting', 'posted'].includes(v.status);

  const upload = async (files: File[]) => {
    let ok = 0;
    for (const file of files) {
      try { await sendClip(v.id, file, p => setUp(`${ok + 1} / ${files.length}: ${p}%`)); ok++; }
      catch (e: any) { showToast(`${file.name}: ${e.message}`, 'error'); }
    }
    setUp('');
    if (picker.current) picker.current.value = '';
    if (ok) showToast(`${ok} clips aa gayi.`, 'success');
    onChange();
  };
  const act = async (action: string, ask?: string) => {
    if (ask && !window.confirm(ask)) return;
    setBusy(true);
    const r = await postJson(`${api}/${v.id}/action`, { action });
    setBusy(false);
    showToast(r.ok ? 'Ho gaya.' : r.data.error || 'Nahi hua, dobara try karein.', r.ok ? 'success' : 'error');
    onChange();
  };
  const send = async (method: string, body?: any) => {
    const r = await authFetch(`${api}/${v.id}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined }).catch(() => null);
    const d = await r?.json().catch(() => ({}));
    showToast(r?.ok ? 'Ho gaya.' : d?.error || 'Nahi hua, dobara try karein.', r?.ok ? 'success' : 'error');
    onChange();
    return Boolean(r?.ok);
  };
  const copy = async (text: string, done: string) => {
    try { await navigator.clipboard.writeText(text); showToast(done, 'success'); } catch { showToast('Copy nahi hua, text ko daba kar copy karein.', 'error'); }
  };
  const phoneLink = async () => {
    const r = await postJson<{ link: string }>(`${api}/${v.id}/link`, {});
    if (!r.ok) return showToast(r.data.error || 'Link nahi bana.', 'error');
    setLink(r.data.link);
    copy(r.data.link, 'Link copy ho gaya, WhatsApp par bhej dijiye. 72 ghante chalega.');
  };

  return (
    <div className="bg-white rounded-3xl border border-slate-200 p-4 sm:p-5 flex flex-col sm:flex-row gap-4">
      {v.videoUrl && <video src={v.videoUrl} poster={v.coverUrl} controls playsInline preload="none" className="w-40 sm:w-36 shrink-0 self-center sm:self-start rounded-2xl bg-slate-900 aspect-[9/16] object-cover" />}
      <div className="flex-1 min-w-0 space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <span className={`rounded-full px-3 py-1 text-xs font-bold ${color}`}>{label}{v.status === 'scheduled' ? ` ${when(v.postAt)}` : ''}</span>
          <span className="text-xs text-slate-500">{v.clips.length} clips{v.useListingPhotos ? ' + property photos' : ''}{v.duration ? ` • ${Math.round(v.duration)} sec` : ''}</span>
        </div>
        <h3 className="font-bold text-slate-900 break-words">{v.hook || v.title || 'Naya video'}</h3>
        {v.error && <p className="text-sm text-red-700">{v.error}</p>}
        {up && <p className="text-sm font-bold text-[#1E4FA8]">Upload {up}</p>}
        {link && <p className="text-xs text-slate-600 break-all select-all">{link}</p>}

        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
          {PLATFORMS.filter(([k]) => v.platforms.includes(k)).map(([k, name]) => {
            const r = v.results?.[k];
            return r?.ok ? (r.url ? <a key={k} href={r.url} target="_blank" rel="noreferrer" className="font-bold text-emerald-700 underline">{name} dekhein</a> : <span key={k} className="font-bold text-emerald-700">{name}: ho gaya</span>)
              : <span key={k} className={r ? 'text-red-700' : 'text-slate-500'}>{name}{r ? `: ${r.error || 'nahi hua'}` : ''}</span>;
          })}
        </div>

        {open && (
          <div className="space-y-2">
            <input className={input} value={f.hook} maxLength={120} placeholder="Pehle 3 second ki line" aria-label="Hook" onChange={e => setF({ ...f, hook: e.target.value })} />
            <input className={input} value={f.title} maxLength={100} placeholder="Title" aria-label="Title" onChange={e => setF({ ...f, title: e.target.value })} />
            <textarea className={input} rows={5} value={f.caption} maxLength={2000} placeholder="Caption" aria-label="Caption" onChange={e => setF({ ...f, caption: e.target.value })} />
            <div className="flex gap-2">
              <button className={`${button} bg-[#1E4FA8] text-white`} onClick={async () => { if (await send('PATCH', f)) setOpen(false); }}>Save</button>
              <button className={`${button} text-slate-600`} onClick={() => setOpen(false)}>Cancel</button>
            </div>
            {v.videoUrl && <p className="text-xs text-slate-500">Pehli line badli hai to "Dobara edit" bhi dabaiye, tabhi video ke andar badlegi.</p>}
          </div>
        )}

        <div className="flex flex-wrap gap-2">
          <input ref={picker} type="file" accept="video/*,image/*" multiple className="hidden" onChange={e => upload(Array.from(e.target.files || []))} />
          {!locked && <button disabled={Boolean(up)} onClick={() => picker.current?.click()} className={`${button} border border-slate-300 text-slate-800`}><Upload className="w-4 h-4" /> Clips daalo</button>}
          {!locked && <button onClick={phoneLink} className={`${button} border border-slate-300 text-slate-800`}><Smartphone className="w-4 h-4" /> Phone ka link</button>}
          {(v.status === 'collecting' || v.status === 'failed') && <button disabled={busy || Boolean(up)} onClick={() => act('edit')} className={`${button} bg-[#F2621E] text-white`}>Video bana do</button>}
          {['ready', 'scheduled'].includes(v.status) && <button disabled={busy} onClick={() => act('edit', 'Video phir se banega. Theek hai?')} className={`${button} border border-slate-300 text-slate-800`}>Dobara edit</button>}
          {v.status === 'ready' && <button disabled={busy} onClick={() => act('schedule')} className={`${button} bg-[#1E4FA8] text-white`}>Agle time par post karo</button>}
          {v.status === 'post_failed' && <button disabled={busy} onClick={() => act('post_now', 'Jahan nahi hua wahan dobara post karein?')} className={`${button} bg-[#1E4FA8] text-white`}>Dobara post karo</button>}
          {['ready', 'scheduled'].includes(v.status) && <button disabled={busy} onClick={() => act('post_now', 'Abhi sab platforms par post kar dein?')} className={`${button} border border-slate-300 text-slate-800`}>Abhi post karo</button>}
          {['scheduled', 'queued'].includes(v.status) && <button disabled={busy} onClick={() => act('hold')} className={`${button} border border-slate-300 text-slate-800`}>Roko</button>}
          {!locked && !open && <button onClick={() => { setF({ hook: v.hook || '', title: v.title || '', caption: v.caption || '' }); setOpen(true); }} className={`${button} border border-slate-300 text-slate-800`}>Text badlo</button>}
          {v.videoUrl && <a href={v.videoUrl} download className={`${button} border border-slate-300 text-slate-800`}><Download className="w-4 h-4" /> Download</a>}
          {v.videoUrl && <button onClick={() => copy(`${v.caption}\n\n${(v.hashtags || []).join(' ')}`, 'Caption copy ho gaya.')} className={`${button} border border-slate-300 text-slate-800`}><Copy className="w-4 h-4" /> Caption</button>}
          {!['editing', 'posting'].includes(v.status) && <button onClick={() => window.confirm('Ye video aur iski clips website se delete kar dein?') && send('DELETE')} aria-label="Delete" className={`${button} text-red-700`}><Trash2 className="w-4 h-4" /></button>}
        </div>
      </div>
    </div>
  );
};

const SettingsBox: React.FC<{ settings: any; onSaved: (s: any) => void }> = ({ settings, onSaved }) => {
  const { showToast } = useApp();
  const [s, setS] = useState({ ...settings });
  const [hook, setHook] = useState('');
  const [key, setKey] = useState('');
  const toggle = (list: any[], x: any) => (list.includes(x) ? list.filter(y => y !== x) : [...list, x]);
  const save = async () => {
    const r = await postJson<{ settings: any }>('/api/social/settings', { autoPost: s.autoPost, platforms: s.platforms, days: s.days, time: s.time, seconds: s.seconds, facebookPageId: s.facebookPageId, instagramId: s.instagramId, googleLocation: s.googleLocation, ...(hook.trim() ? { webhookUrl: hook } : {}) });
    if (!r.ok) return showToast(r.data.error || 'Save nahi hua.', 'error');
    showToast('Settings save ho gayi.', 'success');
    onSaved(r.data.settings);
  };
  const newKey = async () => {
    if (settings.workerKeySet && !window.confirm('Purani key band ho jayegi. Nayi banayein?')) return;
    const r = await postJson<{ key: string }>('/api/social/worker-key', {});
    r.ok ? setKey(r.data.key) : showToast(r.data.error || 'Key nahi bani.', 'error');
  };
  const pill = (on: boolean) => `rounded-full px-3 py-2 text-xs font-bold cursor-pointer border ${on ? 'bg-[#1E4FA8] text-white border-[#1E4FA8]' : 'bg-white text-slate-600 border-slate-300'}`;
  return (
    <div className="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-4 text-sm">
      <label className="flex items-center gap-2 font-bold text-slate-800"><input type="checkbox" checked={s.autoPost} onChange={e => setS({ ...s, autoPost: e.target.checked })} className="w-4 h-4" /> Editing ke baad apne aap post karo</label>
      <div className="space-y-1.5"><p className="font-bold text-slate-800">Kahan</p><div className="flex flex-wrap gap-2">{PLATFORMS.map(([k, n]) => <button key={k} type="button" className={pill(s.platforms.includes(k))} onClick={() => setS({ ...s, platforms: toggle(s.platforms, k) })}>{n}</button>)}</div></div>
      <div className="space-y-1.5"><p className="font-bold text-slate-800">Kin dinon (ek din ek video)</p><div className="flex flex-wrap gap-2">{DAYS.map((d, i) => <button key={d} type="button" className={pill(s.days.includes(i))} onClick={() => setS({ ...s, days: toggle(s.days, i) })}>{d}</button>)}</div></div>
      <div className="grid grid-cols-2 gap-3">
        <label className="space-y-1.5"><span className="font-bold text-slate-800">Time</span><input type="time" className={input} value={s.time} onChange={e => setS({ ...s, time: e.target.value })} /></label>
        <label className="space-y-1.5"><span className="font-bold text-slate-800">Lambai (sec)</span><input type="number" min={12} max={58} className={input} value={s.seconds} onChange={e => setS({ ...s, seconds: Number(e.target.value) })} /></label>
      </div>
      <details className="rounded-xl border border-slate-200 bg-white p-3">
        <summary className="font-bold text-slate-800 cursor-pointer">Connection (ek baar ka kaam)</summary>
        <div className="space-y-3 pt-3">
          <label className="block space-y-1.5"><span>Zapier webhook link {settings.webhookSet && <b className="text-emerald-700">(laga hua hai)</b>}</span><input className={input} value={hook} placeholder="https://hooks.zapier.com/..." onChange={e => setHook(e.target.value)} /></label>
          <label className="block space-y-1.5"><span>Facebook Page ID</span><input className={input} value={s.facebookPageId} onChange={e => setS({ ...s, facebookPageId: e.target.value })} /></label>
          <label className="block space-y-1.5"><span>Instagram account ID</span><input className={input} value={s.instagramId} onChange={e => setS({ ...s, instagramId: e.target.value })} /></label>
          <label className="block space-y-1.5"><span>Google location (accounts/…/locations/…)</span><input className={input} value={s.googleLocation} onChange={e => setS({ ...s, googleLocation: e.target.value })} /></label>
          <button type="button" onClick={newKey} className={`${button} border border-slate-300 text-slate-800`}>Editor ki key banao</button>
          {key && <div className="space-y-1"><p className="text-xs text-slate-600">Ye key sirf abhi dikhegi. GitHub repo → Settings → Secrets → Actions mein <b>AURICITY_WORKER_KEY</b> naam se daaliye. Kisi ko bhejiye mat.</p><p className="break-all select-all rounded-lg bg-slate-100 p-2 font-mono text-xs">{key}</p></div>}
        </div>
      </details>
      <button onClick={save} className={`${button} bg-[#1E4FA8] text-white`}>Save</button>
    </div>
  );
};
