// Turns whatever video link the admin pastes (YouTube watch / youtu.be /
// Shorts / embed, Instagram reel, Vimeo, Google Drive, or a video file the
// admin uploaded) into something the website can actually play.

export type VideoSource =
  | { kind: 'iframe'; src: string; vertical: boolean }
  | { kind: 'file'; src: string }
  | null;

const youtubeId = (u: URL): string => {
  const host = u.hostname.replace(/^www\.|^m\./, '');
  if (host === 'youtu.be') return u.pathname.slice(1).split('/')[0];
  if (host.endsWith('youtube.com') || host.endsWith('youtube-nocookie.com')) {
    if (u.searchParams.get('v')) return u.searchParams.get('v') || '';
    const m = u.pathname.match(/^\/(?:shorts|embed|live|v)\/([^/?#]+)/);
    if (m) return m[1];
  }
  return '';
};

export function toVideoSource(raw?: string | null): VideoSource {
  const value = String(raw || '').trim();
  if (!value) return null;
  // Files uploaded from the admin panel live on our own server.
  if (/^\/uploads\//.test(value) || /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test(value) || value.startsWith('data:video/')) {
    return { kind: 'file', src: value };
  }
  let u: URL;
  try { u = new URL(/^https?:\/\//i.test(value) ? value : `https://${value}`); } catch { return null; }
  const host = u.hostname.replace(/^www\.|^m\./, '');

  const yt = youtubeId(u);
  if (yt && /^[\w-]{6,}$/.test(yt)) {
    return { kind: 'iframe', src: `https://www.youtube.com/embed/${yt}?rel=0&playsinline=1`, vertical: /\/shorts\//.test(u.pathname) };
  }
  if (host === 'instagram.com') {
    const m = u.pathname.match(/^\/(?:[^/]+\/)?(reel|reels|p|tv)\/([^/?#]+)/);
    if (m) return { kind: 'iframe', src: `https://www.instagram.com/${m[1] === 'reels' ? 'reel' : m[1]}/${m[2]}/embed`, vertical: true };
  }
  if (host === 'vimeo.com' || host === 'player.vimeo.com') {
    const m = u.pathname.match(/(\d{6,})/);
    if (m) return { kind: 'iframe', src: `https://player.vimeo.com/video/${m[1]}`, vertical: false };
  }
  if (host === 'drive.google.com') {
    const m = u.pathname.match(/\/file\/d\/([^/]+)/) || (u.searchParams.get('id') ? [null, u.searchParams.get('id')] as any : null);
    if (m && m[1]) return { kind: 'iframe', src: `https://drive.google.com/file/d/${m[1]}/preview`, vertical: false };
  }
  if (host === 'facebook.com' || host === 'fb.watch') {
    return { kind: 'iframe', src: `https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(u.toString())}&show_text=false`, vertical: false };
  }
  return null;
}

/** True when the link is something toVideoSource can play. */
export const isPlayableVideo = (raw?: string | null) => toVideoSource(raw) !== null;
