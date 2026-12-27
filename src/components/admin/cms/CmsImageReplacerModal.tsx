import React, { useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useModalBackHandler } from '../../../utils/useModalBackHandler';
import { useApp } from '../../../context/AppContext';
import { uploadImageFile } from '../common/GalleryImageField';
import { ImagePlus, Loader2, X } from 'lucide-react';

interface CmsImageReplacerModalProps {
  isOpen: boolean;
  onClose: () => void;
  currentImageUrl?: string;
  imageTitle?: string;
  onSelectImage: (newUrl: string) => void;
}

/**
 * Change a photo straight from the phone gallery / laptop folder.
 * (The old media library and "paste image link" options were removed.)
 */
export const CmsImageReplacerModal: React.FC<CmsImageReplacerModalProps> = ({
  isOpen,
  onClose,
  currentImageUrl = '',
  imageTitle = 'Photo badlein',
  onSelectImage,
}) => {
  const { showToast } = useApp();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);

  useModalBackHandler(isOpen, onClose);

  if (!isOpen) return null;

  const pick = async (file?: File | null) => {
    if (!file) return;
    if (!file.type.startsWith('image/')) return showToast('Sirf photo (JPG, PNG, WebP) chunein.', 'error');
    setBusy(true);
    try {
      const r = await uploadImageFile(file);
      onSelectImage(r.url);
      showToast(r.uploaded ? 'Photo badal gayi.' : 'Photo badal gayi (server upload nahi hua, photo page ke saath save hogi).', r.uploaded ? 'success' : 'warning');
      onClose();
    } catch (e: any) {
      showToast(`Photo nahi lag payi: ${e?.message || 'error'}`, 'error');
    } finally {
      setBusy(false);
      if (input.current) input.current.value = '';
    }
  };

  // Straight under <body>, so it always lies above the editor that opened it.
  return createPortal(
    <div id="cms-image-replacer-modal" className="fixed inset-0 z-[400] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm animate-in fade-in duration-200">
      <div className="bg-white w-full max-w-md rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
        <div className="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-slate-50/80">
          <h3 className="text-sm font-black text-slate-900">{imageTitle}</h3>
          <button onClick={onClose} className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer" aria-label="Close">
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-5 space-y-4">
          <div className="relative w-full h-48 rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 overflow-hidden flex items-center justify-center">
            {currentImageUrl ? (
              <img loading="lazy" decoding="async" src={currentImageUrl} alt="Current" className="w-full h-full object-cover" referrerPolicy="no-referrer" />
            ) : (
              <span className="text-xs font-bold text-slate-400">Abhi koi photo nahi hai</span>
            )}
            {busy && (
              <div className="absolute inset-0 bg-white/80 flex items-center justify-center gap-2 text-xs font-bold text-[#1E4FA8]">
                <Loader2 className="w-4 h-4 animate-spin" /> Upload ho raha hai…
              </div>
            )}
          </div>

          <button
            type="button"
            disabled={busy}
            onClick={() => input.current?.click()}
            className="w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-[#1E4FA8] hover:bg-[#163c80] text-white text-sm font-black disabled:opacity-60 cursor-pointer"
          >
            <ImagePlus className="w-4 h-4" /> Gallery se photo chunein
          </button>
          <p className="text-[11px] text-slate-500 text-center">Phone mein gallery khulegi, laptop mein folder. Photo apne aap chhoti hokar upload ho jayegi.</p>
          <input ref={input} type="file" accept="image/*" className="hidden" onChange={e => pick(e.target.files?.[0])} />
        </div>
      </div>
    </div>,
    document.body,
  );
};
