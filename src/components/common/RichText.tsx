import React from 'react';

// Shows a description the way the admin typed it: paragraphs, line breaks,
// "# / ## / ###" headings, "- " or "• " points and **bold** words. Works for
// any language (Marathi, Hindi, English). No HTML from the text is ever run.

const renderInline = (text: string, keyBase: string): React.ReactNode[] => {
  const parts = text.split(/(\*\*[^*]+\*\*|\[[^\]\n]+\]\((?:https?:\/\/|\/)[^\s)]+\))/g);
  return parts.map((part, i) => {
    // [words](https://… or /page): only web addresses, never scripts.
    const l = part.match(/^\[([^\]\n]+)\]\(((?:https?:\/\/|\/)[^\s)]+)\)$/);
    if (l) {
      const inside = l[2].startsWith('/') || l[2].startsWith(window.location.origin);
      return <a key={`${keyBase}-${i}`} href={l[2]} {...(inside ? {} : { target: '_blank', rel: 'noopener noreferrer' })} className="text-[#1E4FA8] font-semibold underline underline-offset-2">{l[1]}</a>;
    }
    const m = part.match(/^\*\*([^*]+)\*\*$/);
    return m ? <strong key={`${keyBase}-${i}`} className="font-black text-slate-900">{m[1]}</strong> : <React.Fragment key={`${keyBase}-${i}`}>{part}</React.Fragment>;
  });
};

export const prepareText = (raw: string): string => {
  let text = String(raw || '').replace(/\r\n?/g, '\n');
  // Text that lost its line breaks still has its "## heading" marks: put the breaks back.
  if (!text.includes('\n') && /\s#{1,3}\s/.test(text)) {
    text = text.replace(/\s+(#{1,3})\s+/g, '\n$1 ').replace(/\s+-\s+(?=\S)/g, '\n- ');
  }
  return text.trim();
};

export const RichText: React.FC<{ text?: string; className?: string }> = ({ text, className = '' }) => {
  const lines = prepareText(text || '').split('\n');
  const blocks: React.ReactNode[] = [];
  let para: string[] = [];
  let list: string[] = [];

  const flushPara = () => {
    if (!para.length) return;
    const k = `p${blocks.length}`;
    blocks.push(
      <p key={k}>
        {para.map((l, i) => (
          <React.Fragment key={`${k}-${i}`}>
            {i > 0 && <br />}
            {renderInline(l, `${k}-${i}`)}
          </React.Fragment>
        ))}
      </p>
    );
    para = [];
  };
  const flushList = () => {
    if (!list.length) return;
    const k = `l${blocks.length}`;
    blocks.push(
      <ul key={k} className="list-disc pl-5 space-y-1">
        {list.map((l, i) => <li key={`${k}-${i}`}>{renderInline(l, `${k}-${i}`)}</li>)}
      </ul>
    );
    list = [];
  };

  lines.forEach(rawLine => {
    const line = rawLine.trim();
    if (!line) { flushPara(); flushList(); return; }
    const h = line.match(/^(#{1,3})\s+(.*)$/);
    if (h) {
      flushPara(); flushList();
      const k = `h${blocks.length}`;
      const size = h[1].length === 1 ? 'text-base' : h[1].length === 2 ? 'text-[15px]' : 'text-sm';
      blocks.push(<p key={k} className={`${size} font-black text-slate-900 pt-1`}>{renderInline(h[2], k)}</p>);
      return;
    }
    const b = line.match(/^[-•*]\s+(.*)$/);
    if (b) { flushPara(); list.push(b[1]); return; }
    flushList();
    para.push(line);
  });
  flushPara(); flushList();

  return <div className={`space-y-2.5 break-words ${className}`}>{blocks}</div>;
};

/** One-line preview for cards: no "#" or "**" marks. */
export const plainText = (raw?: string): string =>
  prepareText(raw || '').replace(/^#{1,3}\s+/gm, '').replace(/\*\*/g, '').replace(/^[-•*]\s+/gm, '').replace(/\s+/g, ' ').trim();
