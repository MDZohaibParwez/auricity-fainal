// Admin media uploads (banner videos, large images). Files are stored on the
// server's disk in UPLOAD_DIR (default ./uploads, kept outside git) and
// served publicly from /uploads/<file>.
import crypto from 'crypto';
import fs from 'fs';
import path from 'path';
import express from 'express';
import { getPrincipal } from './auth';

const TYPES: Record<string, string> = {
  'video/mp4': '.mp4',
  'video/webm': '.webm',
  'video/quicktime': '.mov',
  'image/jpeg': '.jpg',
  'image/png': '.png',
  'image/webp': '.webp',
  'image/gif': '.gif',
};
const MAX_BYTES = Number(process.env.MAX_UPLOAD_MB || 60) * 1024 * 1024;

export function uploadDir() {
  return path.resolve(process.env.UPLOAD_DIR || path.join(process.cwd(), 'uploads'));
}

export function registerMediaRoutes(app: express.Express) {
  const dir = uploadDir();
  fs.mkdirSync(dir, { recursive: true });

  app.post(
    '/api/media',
    (req, res, next) => (getPrincipal(req).admin ? next() : res.status(403).json({ error: 'Admin login required' })),
    express.raw({ type: Object.keys(TYPES), limit: MAX_BYTES }),
    (req, res) => {
      const type = String(req.headers['content-type'] || '').split(';')[0].trim();
      const ext = TYPES[type];
      if (!ext || !Buffer.isBuffer(req.body) || !req.body.length) {
        return res.status(400).json({ error: 'MP4/WebM video ya JPG/PNG/WebP image bhejiye.' });
      }
      const name = `${Date.now()}-${crypto.randomBytes(6).toString('hex')}${ext}`;
      fs.writeFileSync(path.join(dir, name), req.body);
      return res.status(201).json({ url: `/uploads/${name}`, size: req.body.length, type });
    }
  );

  app.use('/uploads', express.static(dir, { maxAge: '30d', immutable: true, fallthrough: false }));

  // Readable error for files over the limit.
  app.use((err: any, _req: express.Request, res: express.Response, next: express.NextFunction) => {
    if (err?.type === 'entity.too.large') {
      return res.status(413).json({ error: `File bahut badi hai (max ${Math.round(MAX_BYTES / 1048576)} MB).` });
    }
    next(err);
  });
}
