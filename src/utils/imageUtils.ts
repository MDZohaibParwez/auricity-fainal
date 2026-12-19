// Every CMS image upload (property photos, banner ads, page images, media
// library) goes through this before it is stored anywhere. Raw phone-camera
// photos are routinely 3-8MB — base64-encoded and saved as-is, a handful of
// those blow past both the server's request-size limit and the browser's
// localStorage quota, which is why uploads used to silently fail to save.
// Downscaling to a sane max dimension and re-encoding as compressed JPEG
// (keeping PNG only when transparency is actually used) cuts typical photos
// down to well under 300KB with no visible quality loss for web display.

const MAX_DIMENSION = 1600; // px, longest side
const JPEG_QUALITY = 0.72;

/** Shapes the website shows photos in, so uploads come out the right size. */
export const IMAGE_ASPECT = {
  property: 4 / 3,   // property cards
  project: 16 / 10,  // project cards and project gallery
  banner: 1.85,      // home page ad banners
} as const;

// A photo this close to the wanted shape is trimmed a little at the edges.
// Anything further off is never cut and keeps its own shape (cards and the
// gallery fit it on screen). Only banners still get a soft blurred backdrop.
const CROP_TOLERANCE = 0.22;

export interface CompressOptions {
  /** Wanted width ÷ height, e.g. 4/3. Leave out to keep the photo's own shape. */
  aspect?: number;
  /** Longest side in px (default 1600). */
  maxDimension?: number;
  /** Put an off-shape photo on a blurred copy of itself (banners only). */
  pad?: boolean;
}

function drawFitted(img: CanvasImageSource, sw: number, sh: number, aspect: number, keepPng: boolean, maxDim = MAX_DIMENSION): HTMLCanvasElement {
  // Output size: target shape, longest side at most MAX_DIMENSION, never upscaled much.
  const longest = Math.min(maxDim, Math.max(sw, sh));
  const outW = aspect >= 1 ? longest : Math.round(longest * aspect);
  const outH = aspect >= 1 ? Math.round(longest / aspect) : longest;
  const canvas = document.createElement('canvas');
  canvas.width = outW;
  canvas.height = outH;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas not supported on this device');
  ctx.imageSmoothingQuality = 'high';

  const srcAspect = sw / sh;
  const off = Math.abs(srcAspect / aspect - 1);

  if (off <= CROP_TOLERANCE) {
    // Small centre trim.
    let cw = sw, ch = sh;
    if (srcAspect > aspect) cw = sh * aspect; else ch = sw / aspect;
    ctx.drawImage(img, (sw - cw) / 2, (sh - ch) / 2, cw, ch, 0, 0, outW, outH);
    return canvas;
  }

  // Whole photo on a blurred background of itself. The blur is made by
  // shrinking a copy to a tiny size and stretching it back, which works the
  // same on every phone browser (Safari has no canvas blur filter).
  if (!keepPng) {
    const cover = Math.max(outW / sw, outH / sh);
    const bw = sw * cover, bh = sh * cover;
    const tiny = document.createElement('canvas');
    tiny.width = Math.max(8, Math.round(outW / 32));
    tiny.height = Math.max(8, Math.round(outH / 32));
    const tctx = tiny.getContext('2d');
    if (tctx) {
      const k = tiny.width / outW;
      tctx.drawImage(img, ((outW - bw) / 2) * k, ((outH - bh) / 2) * k, bw * k, bh * k);
      ctx.drawImage(tiny, 0, 0, outW, outH);
      ctx.fillStyle = 'rgba(15,23,42,0.28)';
      ctx.fillRect(0, 0, outW, outH);
    }
    tiny.width = tiny.height = 0;
  }
  const fit = Math.min(outW / sw, outH / sh);
  const fw = sw * fit, fh = sh * fit;
  ctx.drawImage(img, (outW - fw) / 2, (outH - fh) / 2, fw, fh);
  return canvas;
}

const isHeic = (file: File) => /image\/hei[cf]/i.test(file.type) || /\.(heic|heif)$/i.test(file.name);

/**
 * Opens a photo the way the phone took it: createImageBitmap applies the
 * camera's rotation (EXIF), so portrait photos never end up sideways.
 * Falls back to a plain <img> on browsers without it.
 */
async function loadPhoto(file: File): Promise<{ src: CanvasImageSource; w: number; h: number; done: () => void }> {
  if (typeof createImageBitmap === 'function') {
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' } as ImageBitmapOptions);
      return { src: bmp, w: bmp.width, h: bmp.height, done: () => bmp.close() };
    } catch { /* fall back below */ }
  }
  const url = URL.createObjectURL(file);
  try {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const el = new Image();
      el.onload = () => resolve(el);
      el.onerror = () => reject(new Error(isHeic(file)
        ? 'Ye HEIC photo hai jo is browser mein nahi khulti. Phone camera settings mein format "Most Compatible" (JPG) karein, ya photo ka screenshot upload karein.'
        : 'Could not decode the image'));
      el.src = url;
    });
    return { src: img, w: img.naturalWidth || img.width, h: img.naturalHeight || img.height, done: () => URL.revokeObjectURL(url) };
  } catch (e) {
    URL.revokeObjectURL(url);
    throw e;
  }
}

export async function compressImageFile(file: File, options: CompressOptions = {}): Promise<string> {
  if (!file.type.startsWith('image/') && !isHeic(file)) throw new Error('Not an image file');
  const photo = await loadPhoto(file);
  try {
    // Keep PNG only for images that actually need transparency (e.g.
    // logos/watermarks); everything else becomes a compressed JPEG,
    // which is dramatically smaller for real estate photos.
    const keepPng = file.type === 'image/png' && file.name.toLowerCase().includes('logo');
    const mime = keepPng ? 'image/png' : 'image/jpeg';
    const maxDim = options.maxDimension || MAX_DIMENSION;
    let canvas: HTMLCanvasElement;
    const pad = options.pad ?? options.aspect === IMAGE_ASPECT.banner;
    const offShape = options.aspect && options.aspect > 0
      ? Math.abs((photo.w / photo.h) / options.aspect - 1) > CROP_TOLERANCE
      : false;
    if (options.aspect && options.aspect > 0 && (pad || !offShape)) {
      canvas = drawFitted(photo.src, photo.w, photo.h, options.aspect, keepPng, maxDim);
    } else {
      let width = photo.w, height = photo.h;
      if (width > maxDim || height > maxDim) {
        if (width >= height) {
          height = Math.round((height * maxDim) / width);
          width = maxDim;
        } else {
          width = Math.round((width * maxDim) / height);
          height = maxDim;
        }
      }
      canvas = document.createElement('canvas');
      canvas.width = width;
      canvas.height = height;
      const ctx = canvas.getContext('2d');
      if (!ctx) throw new Error('Canvas not supported on this device');
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(photo.src, 0, 0, width, height);
    }
    const out = canvas.toDataURL(mime, keepPng ? undefined : JPEG_QUALITY);
    // Free memory right away: phones crash on several big canvases.
    canvas.width = canvas.height = 0;
    return out;
  } finally {
    photo.done();
  }
}

// Rough size of a base64 data URL in KB, used to warn the admin before they
// try to save something that still won't fit after compression (e.g. a
// non-image file, or a video accidentally picked from the file dialog).
export function estimateDataUrlSizeKb(dataUrl: string): number {
  const base64 = dataUrl.split(',')[1] || '';
  return Math.round((base64.length * 3) / 4 / 1024);
}
