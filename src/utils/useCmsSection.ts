import { useApp } from '../context/AppContext';
import type { CmsPageSection } from '../types';

/**
 * Text/image of one section of a page, as edited in Admin → Pages Content.
 * Pages fall back to their built-in text when a field is empty.
 */
export function useCmsSection(pageId: string, sectionId = 'header'): Partial<CmsPageSection> {
  const { cmsPages } = useApp();
  return (cmsPages?.[pageId]?.sections?.[sectionId] || {}) as Partial<CmsPageSection>;
}
