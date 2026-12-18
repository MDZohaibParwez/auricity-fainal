import React, { useEffect, useState } from 'react';

export const CUSTOM_OPTION = '__custom__';

interface Option {
  value: string;
  label: string;
}

interface SelectWithCustomProps {
  value: string | undefined;
  onChange: (next: string) => void;
  options: Array<Option | string>;
  /** Classes of the select / input, so each form keeps its own look. */
  className?: string;
  customLabel?: string;
  placeholder?: string;
}

/**
 * A normal dropdown with one extra choice, "Other (type your own)". Picking it
 * shows a text box right under the dropdown; whatever is typed is saved as
 * the value. A saved value that is not in the list opens straight in the box.
 */
export const SelectWithCustom: React.FC<SelectWithCustomProps> = ({
  value,
  onChange,
  options,
  className = '',
  customLabel = '✏️ Other (type your own)',
  placeholder = 'Type here…',
}) => {
  const opts: Option[] = options.map(o => (typeof o === 'string' ? { value: o, label: o } : o));
  const current = value ?? '';
  const isPreset = opts.some(o => o.value === current);
  const [customMode, setCustomMode] = useState<boolean>(!!current && !isPreset);

  useEffect(() => {
    // Keep the box open whenever the saved value is not one of the presets.
    if (current && !opts.some(o => o.value === current)) setCustomMode(true);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [current]);

  const selectValue = customMode ? CUSTOM_OPTION : current;

  return (
    <div className="space-y-1.5">
      <select
        value={selectValue}
        onChange={e => {
          if (e.target.value === CUSTOM_OPTION) {
            setCustomMode(true);
            onChange('');
          } else {
            setCustomMode(false);
            onChange(e.target.value);
          }
        }}
        className={className}
      >
        {!isPreset && !customMode && current === '' && <option value="" disabled>— Select —</option>}
        {opts.map(o => (
          <option key={o.value} value={o.value}>{o.label}</option>
        ))}
        <option value={CUSTOM_OPTION}>{customLabel}</option>
      </select>
      {customMode && (
        <input
          type="text"
          autoFocus={!current}
          value={current}
          onChange={e => onChange(e.target.value)}
          onKeyDown={e => { if (e.key === 'Enter') e.preventDefault(); }}
          placeholder={placeholder}
          className={className}
        />
      )}
    </div>
  );
};
