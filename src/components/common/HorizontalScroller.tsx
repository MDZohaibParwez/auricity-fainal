import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

interface HorizontalScrollerProps {
  children: React.ReactNode;
  /** Classes for the scrolling row itself (flex, gap, padding...). */
  className?: string;
  /** Classes for the outer wrapper. */
  wrapperClassName?: string;
  /** Pixels moved per arrow click. Defaults to ~80% of the visible width. */
  step?: number;
  ariaLabel?: string;
}

/**
 * A horizontal row that can be moved on every device:
 * - touch / trackpad: native swipe
 * - laptop with a normal mouse: the vertical wheel scrolls the row sideways
 *   (only while the row can still move, so the page keeps scrolling at the ends)
 * - left / right arrow buttons appear on desktop whenever there is more to see
 */
export const HorizontalScroller: React.FC<HorizontalScrollerProps> = ({
  children,
  className = '',
  wrapperClassName = '',
  step,
  ariaLabel,
}) => {
  const ref = useRef<HTMLDivElement>(null);
  const [canLeft, setCanLeft] = useState(false);
  const [canRight, setCanRight] = useState(false);

  const update = useCallback(() => {
    const el = ref.current;
    if (!el) return;
    setCanLeft(el.scrollLeft > 4);
    setCanRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 4);
  }, []);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    update();
    el.addEventListener('scroll', update, { passive: true });
    const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(update) : null;
    ro?.observe(el);
    Array.from(el.children).forEach(c => ro?.observe(c as Element));
    window.addEventListener('resize', update);

    const onWheel = (e: WheelEvent) => {
      if (Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return; // already a sideways gesture
      const max = el.scrollWidth - el.clientWidth;
      if (max <= 0) return;
      const atStart = el.scrollLeft <= 0 && e.deltaY < 0;
      const atEnd = el.scrollLeft >= max - 1 && e.deltaY > 0;
      if (atStart || atEnd) return; // let the page scroll
      e.preventDefault();
      el.scrollLeft += e.deltaY;
    };
    el.addEventListener('wheel', onWheel, { passive: false });

    return () => {
      el.removeEventListener('scroll', update);
      el.removeEventListener('wheel', onWheel);
      window.removeEventListener('resize', update);
      ro?.disconnect();
    };
  }, [update, children]);

  const move = (dir: 1 | -1) => {
    const el = ref.current;
    if (!el) return;
    el.scrollBy({ left: dir * (step || Math.max(200, el.clientWidth * 0.8)), behavior: 'smooth' });
  };

  const arrow = 'hidden md:flex absolute top-1/2 -translate-y-1/2 z-10 h-9 w-9 items-center justify-center rounded-full bg-white/95 border border-slate-200 shadow-md text-[#1E4FA8] hover:bg-[#1E4FA8] hover:text-white transition-colors cursor-pointer';

  return (
    <div className={`relative min-w-0 ${wrapperClassName}`}>
      {canLeft && (
        <button type="button" aria-label="Scroll left" onClick={() => move(-1)} className={`${arrow} left-0`}>
          <ChevronLeft className="h-5 w-5" />
        </button>
      )}
      <div ref={ref} aria-label={ariaLabel} className={`overflow-x-auto no-scrollbar ${className}`}>
        {children}
      </div>
      {canRight && (
        <button type="button" aria-label="Scroll right" onClick={() => move(1)} className={`${arrow} right-0`}>
          <ChevronRight className="h-5 w-5" />
        </button>
      )}
    </div>
  );
};
