import React, { useRef, useState } from 'react';
import { Loader2, Plus, Trash2, Upload, X } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import { authFetch } from '../../../utils/apiStore';
import { toVideoSource } from '../../../utils/videoEmbed';
import { GalleryAddButton } from './GalleryImageField';
import type { FloorPlanItem } from '../../../types';

const inputCls = 'w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:border-[#1E4FA8] bg-white';

/** Reads floor plans saved either as the new list or the old single link. */
export const readFloorPlans = (item: { floorPlans?: FloorPlanItem[]; floorPlanUrl?: string } | null | undefined): FloorPlanItem[] => {
  const list = Array.isArray(item?.floorPlans)
    ? item!.floorPlans!.filter(f => f && typeof f.url === 'string' && f.url.trim()).map(f => ({ url: f.url.trim(), label: (f.label || '').trim() }))
    : [];
  if (list.length) return list;
  return item?.floorPlanUrl ? [{ url: item.floorPlanUrl, label: '' }] : [];
};

/* ------------------------------------------------------------------ */
/* Floor plans: several pictures, each with an optional name           */
/* ------------------------------------------------------------------ */
export const FloorPlansEditor: React.FC<{ value: FloorPlanItem[] | undefined; onChange: (next: FloorPlanItem[]) => void }> = ({ value, onChange }) => {
  const plans = Array.isArray(value) ? value : [];
  const update = (idx: number, patch: Partial<FloorPlanItem>) => onChange(plans.map((p, i) => (i === idx ? { ...p, ...patch } : p)));
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <GalleryAddButton label="Floor plan photos add karein" onAdd={urls => onChange([...plans, ...urls.map(url => ({ url, label: '' }))])} />
        <span className="text-[11px] text-slate-500 font-semibold">Ek se zyada photo chun sakte ho. Har plan ka naam likh do (jaise 1 BHK, 2 BHK).</span>
      </div>
      {plans.length > 0 && (
        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
          {plans.map((plan, idx) => (
            <div key={`${plan.url}-${idx}`} className="rounded-xl border border-slate-200 overflow-hidden bg-slate-50">
              <div className="relative aspect-4/3 bg-white">
                <img loading="lazy" decoding="async" src={plan.url} alt={plan.label || `Floor plan ${idx + 1}`} className="w-full h-full object-contain" />
                <button
                  type="button"
                  onClick={() => onChange(plans.filter((_, i) => i !== idx))}
                  className="absolute top-1 right-1 p-1 rounded-full bg-rose-600 text-white opacity-80 hover:opacity-100 cursor-pointer"
                  title="Remove floor plan"
                >
                  <X className="w-3 h-3" />
                </button>
              </div>
              <input
                type="text"
                placeholder="Naam, jaise 2 BHK Type A"
                value={plan.label || ''}
                onChange={e => update(idx, { label: e.target.value })}
                className="w-full px-2.5 py-2 text-[11px] font-semibold border-t border-slate-200 focus:outline-none"
              />
            </div>
          ))}
        </div>
      )}
    </div>
  );
};

/* ------------------------------------------------------------------ */
/* Video: paste a link or upload the video file                        */
/* ------------------------------------------------------------------ */
export const VideoField: React.FC<{
  label: string;
  hint?: string;
  value: string | undefined;
  onChange: (next: string) => void;
  vertical?: boolean;
}> = ({ label, hint, value, onChange, vertical = false }) => {
  const { showToast } = useApp();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState('');
  const current = String(value || '').trim();
  const source = toVideoSource(current);

  const upload = async (file?: File | null) => {
    if (!file) return;
    const maxMb = 60;
    if (!/^video\/(mp4|webm|quicktime)$/.test(file.type)) return showToast('Sirf MP4, WebM ya MOV video upload karein.', 'error');
    if (file.size > maxMb * 1024 * 1024) {
      return showToast(`Video ${maxMb} MB se chhoti honi chahiye (abhi ${(file.size / 1048576).toFixed(1)} MB). Badi video YouTube par daal ke uska link paste karein.`, 'error');
    }
    setBusy(`${(file.size / 1048576).toFixed(1)} MB`);
    try {
      const res = await authFetch('/api/media', { method: 'POST', headers: { 'Content-Type': file.type }, body: file });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.url) throw new Error(data.error || `Server error ${res.status}`);
      onChange(data.url);
      showToast('Video upload ho gayi. Ab Save karein.', 'success');
    } catch (err: any) {
      showToast(`Video upload nahi hui: ${err?.message || 'error'}. YouTube link bhi daal sakte ho.`, 'error');
    } finally {
      setBusy('');
      if (input.current) input.current.value = '';
    }
  };

  return (
    <div className="space-y-2">
      <label className="block text-xs font-black text-slate-700">{label}</label>
      <div className="flex flex-col sm:flex-row gap-2">
        <input
          type="text"
          inputMode="url"
          placeholder="YouTube / Shorts / Instagram reel ka link paste karein"
          value={current}
          onChange={e => onChange(e.target.value)}
          className={inputCls}
        />
        <button
          type="button"
          disabled={!!busy}
          onClick={() => input.current?.click()}
          className="shrink-0 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-[#1E4FA8] hover:bg-[#163c80] text-white text-xs font-black disabled:opacity-60 cursor-pointer"
        >
          {busy ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Upload className="w-3.5 h-3.5" />}
          {busy ? `Upload ho rahi hai (${busy})` : 'Video upload karein'}
        </button>
        <input ref={input} type="file" accept="video/mp4,video/webm,video/quicktime" className="hidden" onChange={e => upload(e.target.files?.[0])} />
      </div>
      {hint && <p className="text-[11px] text-slate-500 font-semibold">{hint}</p>}
      {current && !source && (
        <p className="text-[11px] font-bold text-rose-600">Ye link website par nahi chalega. YouTube, YouTube Shorts, Instagram reel, Vimeo ya Google Drive ka link daalein, ya video upload karein.</p>
      )}
      {source && (
        <div className="flex items-start gap-3">
          <div className={`${vertical ? 'w-28 aspect-[9/16]' : 'w-48 aspect-video'} rounded-xl overflow-hidden bg-slate-900 border border-slate-200`}>
            {source.kind === 'file' ? (
              <video src={source.src} controls playsInline preload="metadata" className="w-full h-full object-contain" />
            ) : (
              <iframe src={source.src} title={label} className="w-full h-full" allow="encrypted-media; picture-in-picture" allowFullScreen />
            )}
          </div>
          <button type="button" onClick={() => onChange('')} className="text-[11px] font-bold text-red-600 hover:underline cursor-pointer">
            Video hatayein
          </button>
        </div>
      )}
    </div>
  );
};

/* ------------------------------------------------------------------ */
/* Simple list of rows (specs, unit sizes, nearby places)              */
/* ------------------------------------------------------------------ */
interface RowColumn<K extends string> {
  key: K;
  placeholder: string;
  className?: string;
}

export function RowsEditor<K extends string>({
  rows,
  columns,
  onChange,
  addLabel,
  emptyHint,
}: {
  rows: Array<Partial<Record<K, string>>> | undefined;
  columns: RowColumn<K>[];
  onChange: (next: Array<Record<K, string>>) => void;
  addLabel: string;
  emptyHint?: string;
}) {
  const list = (Array.isArray(rows) ? rows : []) as Array<Record<K, string>>;
  const blank = () => columns.reduce((acc, c) => ({ ...acc, [c.key]: '' }), {} as Record<K, string>);
  const update = (idx: number, key: K, v: string) => onChange(list.map((r, i) => (i === idx ? { ...r, [key]: v } : r)));
  return (
    <div className="space-y-2">
      {list.length === 0 && emptyHint && <p className="text-[11px] text-slate-500 font-semibold">{emptyHint}</p>}
      {list.map((row, idx) => (
        <div key={idx} className="flex items-center gap-2">
          {columns.map(col => (
            <input
              key={col.key}
              type="text"
              placeholder={col.placeholder}
              value={row?.[col.key] || ''}
              onChange={e => update(idx, col.key, e.target.value)}
              className={`${inputCls} ${col.className || 'flex-1'}`}
            />
          ))}
          <button
            type="button"
            onClick={() => onChange(list.filter((_, i) => i !== idx))}
            className="shrink-0 p-2 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-100 cursor-pointer"
            title="Remove"
          >
            <Trash2 className="w-3.5 h-3.5" />
          </button>
        </div>
      ))}
      <button
        type="button"
        onClick={() => onChange([...list, blank()])}
        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-dashed border-[#1E4FA8] text-[#1E4FA8] text-xs font-black hover:bg-blue-50 cursor-pointer"
      >
        <Plus className="w-3.5 h-3.5" /> {addLabel}
      </button>
    </div>
  );
}

/** Drops rows where every box is empty, and trims text. */
export function cleanRows<T extends Record<string, any>>(rows: T[] | undefined, required: Array<keyof T>): T[] | undefined {
  if (!Array.isArray(rows)) return undefined;
  const out = rows
    .map(r => Object.fromEntries(Object.entries(r || {}).map(([k, v]) => [k, typeof v === 'string' ? v.trim() : v])) as T)
    .filter(r => required.every(k => String(r[k] ?? '').trim() !== ''));
  return out;
}
