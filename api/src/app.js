import express from 'express';
import compression from 'compression';
import helmet from 'helmet';
import { rateLimit } from 'express-rate-limit';
import { createAuth } from './auth.js';
import { createRouter } from './routes.js';

/** Builds the Express app. It is a server-to-server API (the Laravel site, another site…), so there is no CORS. */
export function createApp({ store, schedules, scheduler, clients, queue, outbox, renderPdf, log }) {
  const app = express();
  app.set('trust proxy', 1); // Caddy in front
  app.disable('x-powered-by');

  app.use(helmet());
  app.use(compression());
  app.use(rateLimit({ windowMs: 60_000, limit: 600, standardHeaders: 'draft-8', legacyHeaders: false }));

  app.get('/health', (_req, res) => {
    try {
      store.stats();
      res.json({ ok: true });
    } catch {
      res.status(503).json({ ok: false });
    }
  });

  const auth = createAuth(clients);
  app.use('/v1', auth.authenticate, express.json({ limit: '1mb' }), createRouter({ store, schedules, scheduler, queue, outbox, renderPdf, log, requireRole: auth.requireRole }));

  app.use((_req, res) => res.status(404).json({ error: 'route_not_found' }));

  // Express identifies error handlers by their 4 parameters, so `_next` must stay.
  app.use((err, _req, res, _next) => {
    if (err.type === 'entity.parse.failed') return res.status(400).json({ error: 'invalid_json' });
    if (err.type === 'entity.too.large') return res.status(413).json({ error: 'payload_too_large' });
    log.error('requête en erreur', { error: err.message });
    res.status(500).json({ error: 'internal_error' });
  });

  return app;
}
