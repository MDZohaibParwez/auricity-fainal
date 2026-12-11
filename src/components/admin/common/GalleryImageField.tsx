import React, { useRef, useState } from 'react';
import { ImagePlus, Loader2, RefreshCw, Trash2 } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import { authFetch } from '../../../utils/apiStore';
import { compressImageFile } from '../../../utils/imageUtils';
export { IMAGE_ASPECT } from '../../../utils/imageUtils';

const dataUrlToBlob = (dataUrl: string): Blob => {
  const [head, b64] = dataUrl.split(',');
  const mime = /data:([^;]+)/.exec(head)?.[1] || 'image/jpeg';
  const bin = atob(b64);
  const arr = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
  return new Blob([arr], { type: mime });
};

/**
 * Takes a photo picked from the phone gallery / laptop folder, makes it
 * smaller, uploads it to the website server and returns its address.
 * If the server upload fails, the compressed photo itself is returned so the
 * admin's work is not lost.
 */
export async function uploadImageFile(file: File, aspect?: number): Promise<{ url: string; uploaded: boolean; error?: string }> {
  const dataUrl = await compressImageFile(file, { aspect });
  try {
    const blob = dataUrlToBlob(dataUrl);
    const res = await authFetch('/api/media', { method: 'POST', headers: { 'Content-Type': blob.type }, body: blob });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.url) throw new Error(data.error || `Server error ${res.status}`);
    return { url: data.url, uploaded: true };
  } catch (e: any) {
    return { url: dataUrl, uploaded: false, error: e?.message || 'Upload failed' };
  }
}

interface FieldProps {
  value?: string;
  onChange: (url: string) => void;
  label?: string;
  hint?: string;
  /** Tailwind classes for the preview box size. */
  previewClassName?: string;
  allowRemove?: boolean;
  className?: string;
  /** Shape the photo is fitted to on upload (width ÷ height), e.g. IMAGE_ASPECT.property. */
  aspect?: number;
}

/** One photo: preview + "Gallery se photo chunein" button. No URL typing. */
export const GalleryImageField: React.FC<FieldProps> = ({
  value, onChange, label, hint, previewClassName = 'w-full h-36', allowRemove = true, className = '', aspect,
}) => {
  const { showToast } = useApp();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);

  const pick = async (file?: File | null) => {
    if (!file) return;
    if (!file.type.startsWith('image/') && !/\.(heic|heif)$/i.test(file.name)) return showToast('Sirf photo (JPG, PNG, WebP) chunein.', 'error');
    setBusy(true);
    try {
      const r = await uploadImageFile(file, aspect);
      onChange(r.url);
      showToast(r.uploaded ? 'Photo lag gayi.' : 'Photo lag gayi (server upload nahi hua, photo page ke saath save hogi).', r.uploaded ? 'success' : 'warning');
    } catch (e: any) {
      showToast(`Photo nahi lag payi: ${e?.message || 'error'}`, 'error');
    } finally {
      setBusy(false);
      if (input.current) input.current.value = '';
    }
  };

  return (
    <div className={`space-y-1.5 ${className}`}>
      {label && <span className="block text-xs font-bold text-slate-700">{label}</span>}
      <div className={`relative rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 overflow-hidden flex items-center justify-center ${previewClassName}`}>
        {value ? (
          <img loading="lazy" decoding="async" src={value} alt="" className="w-full h-full object-cover" referrerPolicy="no-referrer" />
        ) : (
          <button type="button" onClick={() => input.current?.click()} className="flex flex-col items-center gap-1 text-slate-400 hover:text-[#1E4FA8] cursor-pointer p-4">
            <ImagePlus className="w-7 h-7" />
            <span className="text-xs font-bold">Gallery se photo chunein</span>
          </button>
        )}
        {busy && (
          <div className="absolute inset-0 bg-white/80 flex items-center justify-center gap-2 text-xs font-bold text-[#1E4FA8]">
            <Loader2 className="w-4 h-4 animate-spin" /> Upload ho raha hai…
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <button
          type="button"
          disabled={busy}
          onClick={() => input.current?.click()}
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#1E4FA8] hover:bg-[#163c80] text-white text-xs font-black disabled:opacity-60 cursor-pointer"
        >
          {value ? <RefreshCw className="w-3.5 h-3.5" /> : <ImagePlus className="w-3.5 h-3.5" />}
          {value ? 'Photo badlein' : 'Gallery se photo chunein'}
        </button>
        {value && allowRemove && (
          <button type="button" onClick={() => onChange('')} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50 cursor-pointer">
            <Trash2 className="w-3.5 h-3.5" /> Hatayein
          </button>
        )}
      </div>
      {hint && <p className="text-[10px] text-slate-400">{hint}</p>}
      <input ref={input} type="file" accept="image/*" className="hidden" onChange={e => pick(e.target.files?.[0])} />
    </div>
  );
};

/** Button that adds one or more photos from the gallery to a list. */
export const GalleryAddButton: React.FC<{ onAdd: (urls: string[]) => void; label?: string; className?: string; aspect?: number }> = ({
  onAdd, label = 'Gallery se photos add karein', className = '', aspect,
}) => {
  const { showToast } = useApp();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState('');

  const pick = async (files: FileList | null) => {
    const list = Array.from(files || []).filter(f => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name));
    if (!list.length) return;
    const urls: string[] = [];
    let fallback = 0;
    for (let i = 0; i < list.length; i++) {
      setBusy(`${i + 1}/${list.length}`);
      try {
        const r = await uploadImageFile(list[i], aspect);
        urls.push(r.url);
        if (!r.uploaded) fallback++;
      } catch (e: any) { if (/HEIC/.test(e?.message || '')) showToast(e.message, 'error'); }
    }
    setBusy('');
    if (input.current) input.current.value = '';
    if (urls.length) {
      onAdd(urls);
      showToast(`${urls.length} photo add ho gayi${fallback ? ` (${fallback} server pe upload nahi hui, page ke saath save hongi)` : ''}.`, fallback ? 'warning' : 'success');
    } else {
      showToast('Photo nahi lag payi. Dusri photo try karein.', 'error');
    }
  };

  return (
    <>
      <button
        type="button"
        disabled={!!busy}
        onClick={() => input.current?.click()}
        className={`inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-[#1E4FA8] hover:bg-[#163c80] text-white text-xs font-black disabled:opacity-60 cursor-pointer ${className}`}
      >
        {busy ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <ImagePlus className="w-3.5 h-3.5" />}
        {busy ? `Upload ho raha hai ${busy}` : label}
      </button>
      <input ref={input} type="file" accept="image/*" multiple className="hidden" onChange={e => pick(e.target.files)} />
    </>
  );
};
