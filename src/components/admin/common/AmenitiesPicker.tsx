import React, { useState } from 'react';
import { CheckCircle2, Plus, X } from 'lucide-react';

interface AmenitiesPickerProps {
  /** Ready-made amenities shown as tick buttons. */
  presets: string[];
  /** Amenities currently selected (presets + the admin's own). */
  value: string[] | undefined;
  onChange: (next: string[]) => void;
  /** 'project' = green two-column list, 'property' = blue four-column chips (matches each form's old look). */
  variant?: 'project' | 'property';
  /** Heading over the "add your own" box. */
  addTitle?: string;
  addPlaceholder?: string;
}

/**
 * Amenity checklist with an "add your own" box, so the admin is not limited
 * to the fixed list. Custom amenities are saved in the same `amenities` array.
 */
export const AmenitiesPicker: React.FC<AmenitiesPickerProps> = ({ presets, value, onChange, variant = 'project', addTitle = 'Add Your Own Amenity', addPlaceholder = 'e.g. Temple, Lift, 24 Hrs Water Supply (comma se kai ek saath)' }) => {
  const selected = Array.isArray(value) ? value : [];
  const [draft, setDraft] = useState('');
  const presetKeys = new Set(presets.map(p => p.toLowerCase()));
  const customs = selected.filter(a => !presetKeys.has(a.toLowerCase()));

  const toggle = (name: string) => {
    const exists = selected.includes(name);
    onChange(exists ? selected.filter(a => a !== name) : [...selected, name]);
  };

  const addCustom = () => {
    const names = draft.split(',').map(s => s.trim().replace(/\s+/g, ' ')).filter(Boolean);
    if (!names.length) return;
    const next = [...selected];
    names.forEach(n => {
      const preset = presets.find(p => p.toLowerCase() === n.toLowerCase());
      const finalName = preset || n.slice(0, 80);
      if (!next.some(a => a.toLowerCase() === finalName.toLowerCase())) next.push(finalName);
    });
    onChange(next);
    setDraft('');
  };

  const removeCustom = (name: string) => onChange(selected.filter(a => a !== name));

  const isProject = variant === 'project';
  const gridCls = isProject ? 'grid grid-cols-1 sm:grid-cols-2 gap-2' : 'grid grid-cols-2 sm:grid-cols-4 gap-2';

  return (
    <div className="space-y-3">
      <div className={gridCls}>
        {presets.map(amenity => {
          const isSelected = selected.includes(amenity);
          return isProject ? (
            <button
              type="button"
              key={amenity}
              onClick={() => toggle(amenity)}
              className={`px-3 py-2 rounded-xl text-xs font-bold text-left transition-all border cursor-pointer flex items-center justify-between ${
                isSelected
                  ? 'bg-emerald-50 border-emerald-600 text-emerald-800'
                  : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
              }`}
            >
              <span>{amenity}</span>
              {isSelected && <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />}
            </button>
          ) : (
            <button
              type="button"
              key={amenity}
              onClick={() => toggle(amenity)}
              className={`p-2.5 rounded-xl border text-xs font-bold text-left transition-all ${
                isSelected
                  ? 'bg-blue-50 border-blue-400 text-[#1E4FA8]'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              }`}
            >
              {isSelected ? '✓ ' : '+ '}{amenity}
            </button>
          );
        })}

        {customs.map(amenity => (
          <div
            key={`custom-${amenity}`}
            className={isProject
              ? 'px-3 py-2 rounded-xl text-xs font-bold border flex items-center justify-between gap-2 bg-emerald-50 border-emerald-600 text-emerald-800'
              : 'p-2.5 rounded-xl border text-xs font-bold flex items-center justify-between gap-2 bg-blue-50 border-blue-400 text-[#1E4FA8]'}
          >
            <span className="truncate">{isProject ? amenity : `✓ ${amenity}`}</span>
            <button
              type="button"
              onClick={() => removeCustom(amenity)}
              className="p-0.5 rounded-full hover:bg-white/80 text-slate-500 hover:text-rose-600 cursor-pointer shrink-0"
              title="Remove"
              aria-label={`Remove ${amenity}`}
            >
              <X className="w-3.5 h-3.5" />
            </button>
          </div>
        ))}
      </div>

      <div>
        <label className="block text-xs font-black text-slate-700 mb-1">
          {addTitle}
        </label>
        <div className="flex gap-2">
          <input
            type="text"
            value={draft}
            onChange={e => setDraft(e.target.value)}
            onKeyDown={e => {
              if (e.key === 'Enter') { e.preventDefault(); addCustom(); }
            }}
            placeholder={addPlaceholder}
            className="flex-1 min-w-0 px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:border-[#1E4FA8]"
          />
          <button
            type="button"
            onClick={addCustom}
            disabled={!draft.trim()}
            className="px-4 py-2.5 rounded-xl text-xs font-black text-white bg-[#1E4FA8] hover:bg-[#163c80] disabled:opacity-50 cursor-pointer flex items-center gap-1 shrink-0"
          >
            <Plus className="w-3.5 h-3.5" />
            <span>Add</span>
          </button>
        </div>
      </div>
    </div>
  );
};
