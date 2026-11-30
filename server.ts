import path from 'path';
import express from 'express';
import { createApp } from './server-app';

// Node hosting entry point (MilesWeb cPanel "Setup Node.js App", a VPS,
// `npm start` locally). Builds the API app, serves the built frontend from
// dist/ and listens on PORT (Passenger on cPanel provides it automatically).
async function startServer() {
  const app = createApp();
  const PORT = Number(process.env.PORT) || 3000;

  if (process.env.NODE_ENV !== 'production') {
    // Dev only: vite is a dev dependency and is not installed on the live server.
    const { createServer: createViteServer } = await import('vite');
    const vite = await createViteServer({ server: { middlewareMode: true }, appType: 'spa' });
    app.use(vite.middlewares);
  } else {
    const distPath = path.join(process.cwd(), 'dist');
    // Hashed assets can be cached for a long time; index.html must not be.
    app.use('/assets', express.static(path.join(distPath, 'assets'), { immutable: true, maxAge: '1y' }));
    app.use(express.static(distPath, { index: false, maxAge: '1h' }));
    app.get('*', (req, res) => {
      if (req.path.startsWith('/api/')) return res.status(404).json({ error: 'Not found' });
      res.setHeader('Cache-Control', 'no-cache');
      res.sendFile(path.join(distPath, 'index.html'));
    });
  }

  app.listen(PORT, () => {
    console.log(`Auricity server running on port ${PORT} (${process.env.NODE_ENV || 'development'})`);
  });
}

startServer().catch(err => {
  console.error('Failed to start Auricity server:', err);
  process.exit(1);
});
