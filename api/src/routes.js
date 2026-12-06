import { readFileSync } from 'node:fs';
import { Router } from 'express';
import { MAX_HTML_LENGTH } from './pdf.js';
import { isScanId, toPublicScan } from './scans.js';
import { isScheduleId, normalizeSettings } from './schedules.js';
import { parseScanUrl, resolvesToPublic } from './urlGuard.js';

const ENGINE_VERSION = JSON.parse(readFileSync(new URL('../package.json', import.meta.url), 'utf8')).version;
const MAX_BULK = 500;
const MAX_PENDING_PER_EMAIL = 3;
const MAX_RECIPIENTS = 10;
const MAX_SCHEDULES_PER_CLIENT = 200;
const BULK_DNS_CONCURRENCY = 8;
const LOCALES = new Set(['fr', 'en']);
const STATUSES = new Set(['queued', 'running', 'done', 'error', 'canceled']);
const KIND_VALUES = new Set(['public', 'manual', 'schedule', 'bulk']);
const EMAIL_PATTERN = /^[^\s@]{1,64}@[^\s@]{1,190}\.[^\s@]{2,}$/;
const OWNER_PATTERN = /^[\w.:@-]{1,64}$/;
const HEX32 = /^[0-9a-f]{32}$/;
const MAX_OWNERS_FILTER = 50;

const clampInt = (value, fallback, min, max) => {
  const n = Number.parseInt(value, 10);
  return Number.isNaN(n) ? fallback : Math.min(Math.max(n, min), max);
};

/** One normalised e-mail address, or null when it is not one. */
const parseEmail = value => {
  const mail = typeof value === 'string' ? value.trim().toLowerCase() : '';
  return mail.length <= 254 && EMAIL_PATTERN.test(mail) ? mail : null;
};

/** A list of e-mail addresses (deduplicated, at most 10), or null when one is invalid. `undefined` means "not given". */
function parseRecipients(value) {
  if (value === undefined) return undefined;
  if (!Array.isArray(value) || value.length > MAX_RECIPIENTS) return null;
  const mails = value.map(parseEmail);
  return mails.includes(null) ? null : [...new Set(mails)];
}

const parseOwner = value => (value === undefined ? undefined : typeof value === 'string' && OWNER_PATTERN.test(value) ? value : null);

/** Runs `fn` over `items` with bounded concurrency, preserving order. */
async function mapLimit(items, limit, fn) {
  const out = new Array(items.length);
  let next = 0;
  await Promise.all(Array.from({ length: Math.min(limit, items.length) }, async () => {
    while (next < items.length) {
      const i = next++;
      out[i] = await fn(items[i]);
    }
  }));
  return out;
}

/** Validates + normalises a URL; returns { url, host } or { reason }. */
async function checkUrl(raw) {
  const parsed = parseScanUrl(raw);
  if (!parsed) return { reason: 'invalid_url' };
  if (!(await resolvesToPublic(parsed.hostname))) return { reason: 'non_public_host' };
  return { url: parsed.href, host: parsed.hostname.toLowerCase() };
}

const isAdmin = req => req.client.role === 'admin';
/** A scan or schedule is visible to its client and to the admin. */
const owns = (req, ownerId) => isAdmin(req) || ownerId === req.client.id;

/** A comma-separated list of at most `max` distinct values that each pass `valid`; undefined when not given, null when invalid. */
const parseList = (raw, valid, max) => {
  if (raw === undefined) return undefined;
  const values = [...new Set(String(raw).split(',').filter(Boolean))];
  return values.length && values.length <= max && values.every(valid) ? values : null;
};

const parseStatuses = raw => {
  if (raw === undefined) return { statuses: undefined };
  const statuses = String(raw).split(',').filter(Boolean);
  return statuses.length && statuses.length <= 5 && statuses.every(s => STATUSES.has(s)) ? { statuses } : { error: 'invalid_status' };
};

export function createRouter({ store, schedules, scheduler, queue, outbox, renderPdf, log, requireRole }) {
  const router = Router();
  const adminOnly = requireRole('admin');
  const staff = requireRole('client', 'admin');
  const anyRole = requireRole('public', 'client', 'admin');

  async function enqueueScan({ url: rawUrl, kind, clientId, email, locale, consent, owner, recipients, batch }) {
    const checked = await checkUrl(rawUrl);
    if (checked.reason) return { reason: checked.reason };
    const scan = store.create({ ...checked, kind, clientId, email, locale, consent, owner, recipients, batch });
    queue.poke();
    return { scan };
  }

  /** A scan of the caller (or any scan for the admin), or null. A scan of someone else is a plain 404. */
  const ownedScan = (req, id) => {
    const scan = store.getById(id);
    return scan && owns(req, scan.clientId) ? scan : null;
  };

  /** Stops the run (if any) after the status change: the order matters, the worker must find the scan already canceled. */
  const stop = scan => {
    if (!store.cancel(scan.id)) return false;
    queue.abort(scan.id);
    // Canceling the last waiting scan of a list settles it: the client is told, so it can report on the scans that did finish.
    if (scan.batch && store.batchOpen(scan.batch) === 0) outbox.enqueue('scan.canceled', store.getById(scan.id));
    return true;
  };

  // GET /v1/me — who the key belongs to.
  router.get('/me', (req, res) => res.json({ id: req.client.id, name: req.client.name, role: req.client.role, version: ENGINE_VERSION }));

  // POST /v1/scans — one scan. The `public` role must give an e-mail and consent; the others may give an `owner`
  // (an opaque reference of their own, e.g. a user id, to filter lists on) and `recipients` (addresses that get the report).
  router.post('/scans', async (req, res) => {
    const { url, email, locale, consent } = req.body ?? {};
    if (locale !== undefined && !LOCALES.has(locale)) return res.status(400).json({ error: 'invalid_locale' });

    const mail = typeof email === 'string' ? email.trim().toLowerCase() : null;
    if (mail !== null && !parseEmail(mail)) return res.status(400).json({ error: 'invalid_email' });
    const isPublic = req.client.role === 'public';
    const recipients = parseRecipients(req.body?.recipients);
    const owner = parseOwner(req.body?.owner);
    if (recipients === null) return res.status(400).json({ error: 'invalid_recipients' });
    if (owner === null) return res.status(400).json({ error: 'invalid_owner' });
    if (isPublic) {
      if (recipients !== undefined || owner !== undefined) return res.status(400).json({ error: 'not_allowed' });
      if (!mail) return res.status(400).json({ error: 'email_required' });
      if (consent !== true) return res.status(400).json({ error: 'consent_required' });
      if (store.pendingForEmail(mail) >= MAX_PENDING_PER_EMAIL) return res.status(429).json({ error: 'too_many_pending' });
    }
    if (store.isFull()) return res.status(507).json({ error: 'storage_full' });

    const { scan, reason } = await enqueueScan({
      url, kind: isPublic ? 'public' : 'manual', clientId: req.client.id, email: mail, locale: locale ?? 'fr', consent: consent === true,
      owner: owner ?? null, recipients: recipients ?? [],
    });
    if (reason) return res.status(400).json({ error: reason });
    res.status(202).json({ id: scan.id, token: scan.token, status: scan.status, position: store.position(scan) });
  });

  // POST /v1/scans/bulk — admin list of URLs, lowest priority; `owner` and `recipients` apply to every scan of the list.
  router.post('/scans/bulk', adminOnly, async (req, res) => {
    const { urls } = req.body ?? {};
    const owner = parseOwner(req.body?.owner);
    const recipients = parseRecipients(req.body?.recipients);
    if (owner === null) return res.status(400).json({ error: 'invalid_owner' });
    if (recipients === null) return res.status(400).json({ error: 'invalid_recipients' });
    if (!Array.isArray(urls) || !urls.length || urls.length > MAX_BULK) return res.status(400).json({ error: 'invalid_urls' });
    if (store.isFull()) return res.status(507).json({ error: 'storage_full' });

    const batch = store.newBatch();
    const results = await mapLimit([...new Set(urls)], BULK_DNS_CONCURRENCY, async raw => {
      const { scan, reason } = await enqueueScan({
        url: raw, kind: 'bulk', clientId: req.client.id, email: null, locale: 'fr', consent: false, owner: owner ?? null, recipients: recipients ?? [], batch,
      });
      return scan ? { accepted: { id: scan.id, token: scan.token, url: scan.url } } : { rejected: { url: String(raw).slice(0, 200), reason } };
    });
    res.status(202).json({
      batch,
      accepted: results.filter(r => r.accepted).map(r => r.accepted),
      rejected: results.filter(r => r.rejected).map(r => r.rejected),
    });
  });

  // GET /v1/scans — paginated list: the caller's own scans, or all of them for the admin. Filters: status, owner and kind
  // (each one value or several, comma-separated), host, pinned=1, schedule, batch, q (+ q_owner: owners that also match the text); and for the admin client / not_client (the
  // scans made through one client, or through any other).
  router.get('/scans', staff, (req, res) => {
    const { host, q, schedule, batch } = req.query;
    const { statuses, error } = parseStatuses(req.query.status);
    if (error) return res.status(400).json({ error });
    const owners = parseList(req.query.owner, value => OWNER_PATTERN.test(value), MAX_OWNERS_FILTER);
    const matchOwners = parseList(req.query.q_owner, value => OWNER_PATTERN.test(value), MAX_OWNERS_FILTER);
    if (owners === null || matchOwners === null) return res.status(400).json({ error: 'invalid_owner' });
    const kinds = parseList(req.query.kind, value => KIND_VALUES.has(value), KIND_VALUES.size);
    if (kinds === null) return res.status(400).json({ error: 'invalid_kind' });
    const clientFilter = parseList(req.query.client, value => HEX32.test(value), 1);
    const otherClients = parseList(req.query.not_client, value => HEX32.test(value), 1);
    if (clientFilter === null || otherClients === null) return res.status(400).json({ error: 'invalid_client' });
    res.json(store.list({
      limit: clampInt(req.query.limit, 25, 1, 200),
      offset: clampInt(req.query.offset, 0, 0, 1_000_000),
      statuses,
      host: typeof host === 'string' ? host.toLowerCase() : undefined,
      q: typeof q === 'string' && q ? q.slice(0, 100) : undefined,
      owners,
      qOwners: matchOwners,
      kinds,
      pinned: req.query.pinned === '1',
      scheduleId: typeof schedule === 'string' && isScheduleId(schedule) ? schedule : undefined,
      batch: typeof batch === 'string' && isScanId(batch) ? batch : undefined,
      clientId: isAdmin(req) ? clientFilter?.[0] : req.client.id,
      notClientId: isAdmin(req) ? otherClients?.[0] : undefined,
    }));
  });

  // GET /v1/scans/:id — full view with the report when finished, and the scan it follows in its series (for before/after).
  router.get('/scans/:id', staff, async (req, res) => {
    const scan = ownedScan(req, req.params.id);
    if (!scan) return res.status(404).json({ error: 'not_found' });
    res.json({
      scan,
      report: scan.status === 'done' ? await store.readReport(scan.id) : null,
      previous: scan.status === 'done' ? store.previous(scan) : null,
      history: scan.status === 'done' ? store.history(scan) : [],
    });
  });

  // GET /v1/public/:token — what visitor-facing pages may see (no id, no e-mail).
  router.get('/public/:token', anyRole, async (req, res) => {
    const row = store.getRowByToken(req.params.token);
    if (!row || !owns(req, row.client_id)) return res.status(404).json({ error: 'not_found' });
    const scan = store.getById(row.id);
    const previous = row.status === 'done' ? store.previous(scan) : null;
    res.json({
      scan: toPublicScan(row),
      position: row.status === 'queued' ? store.position(scan) : 0,
      report: row.status === 'done' ? await store.readReport(row.id) : null,
      previous: previous && { finishedAt: previous.finishedAt, scores: previous.scores },
      // The visitor's own series (same e-mail): when and how well, nothing that identifies a scan but its public token.
      history: row.status === 'done' ? store.history(scan).map(({ token, finishedAt, scores, engineVersion }) => ({ token, finishedAt, scores, engineVersion })) : [],
    });
  });

  // POST /v1/public/:token/cancel — the visitor who waits for a scan can stop it.
  router.post('/public/:token/cancel', anyRole, (req, res) => {
    const row = store.getRowByToken(req.params.token);
    if (!row || !owns(req, row.client_id)) return res.status(404).json({ error: 'not_found' });
    if (!stop(store.getById(row.id))) return res.status(409).json({ error: 'not_cancelable' });
    res.json({ ok: true });
  });

  router.post('/scans/:id/cancel', staff, (req, res) => {
    const scan = ownedScan(req, req.params.id);
    if (!scan) return res.status(404).json({ error: 'not_found' });
    if (!stop(scan)) return res.status(409).json({ error: 'not_cancelable' });
    res.json({ ok: true });
  });

  router.delete('/scans/:id', staff, async (req, res) => {
    const scan = ownedScan(req, req.params.id);
    if (!scan) return res.status(404).json({ error: 'not_found' });
    stop(scan); // a scan still running is canceled first so its run does not write a report that nobody owns
    if (!(await store.remove(scan.id))) return res.status(404).json({ error: 'not_found' });
    res.json({ ok: true });
  });

  router.post('/scans/:id/pin', staff, (req, res) => {
    if (typeof req.body?.pinned !== 'boolean') return res.status(400).json({ error: 'invalid_pinned' });
    if (!ownedScan(req, req.params.id) || !store.setPinned(req.params.id, req.body.pinned)) return res.status(404).json({ error: 'not_found' });
    res.json({ ok: true });
  });

  // POST /v1/pdf — prints an HTML document (a report page of the caller) to a PDF. One at a time: 503 `busy` means "try again shortly".
  router.post('/pdf', adminOnly, async (req, res) => {
    const { html } = req.body ?? {};
    if (typeof html !== 'string' || !html.trim() || html.length > MAX_HTML_LENGTH) return res.status(400).json({ error: 'invalid_html' });
    try {
      res.type('application/pdf').send(await renderPdf(html));
    } catch (err) {
      if (err.code === 'busy') return res.status(503).set('Retry-After', '15').json({ error: 'busy' });
      log.error('pdf en échec', { error: err.message });
      res.status(500).json({ error: 'pdf_failed' });
    }
  });

  router.get('/queue', adminOnly, (_req, res) => res.json({ ...store.stats(), webhookPending: outbox.pendingCount() }));

  router.get('/stats', adminOnly, (_req, res) => res.json(store.durations()));

  // ---- Schedules: recurring scans whose report is e-mailed to `recipients`. ------------------------------------------

  /** A date given in milliseconds: `fallback` when absent, null to clear it, undefined when it is not a plausible instant (2020 to 2100). */
  const parseInstant = (value, fallback) => {
    if (value === undefined) return fallback;
    if (value === null) return null;
    return Number.isInteger(value) && value >= 1577836800000 && value <= 4102444800000 ? value : undefined;
  };

  /** Validates the body of a creation (`current` = null) or an update; returns the fields to store or `{ error }`. */
  async function readSchedule(body, current = null) {
    const input = body ?? {};
    const owner = parseOwner(input.owner);
    if (owner === null) return { error: 'invalid_owner' };
    const recipients = parseRecipients(input.recipients);
    if (recipients === null) return { error: 'invalid_recipients' };
    if (input.locale !== undefined && !LOCALES.has(input.locale)) return { error: 'invalid_locale' };
    if (input.active !== undefined && typeof input.active !== 'boolean') return { error: 'invalid_active' };
    const startsAt = parseInstant(input.startsAt, current?.startsAt ?? null);
    const endsAt = parseInstant(input.endsAt, current?.endsAt ?? null);
    if (startsAt === undefined) return { error: 'invalid_start' };
    if (endsAt === undefined || (endsAt !== null && startsAt !== null && endsAt <= startsAt)) return { error: 'invalid_end' };

    const name = input.name === undefined ? current?.name : String(input.name).trim();
    if (!name || name.length > 80) return { error: 'invalid_name' };

    let { url, host } = current ?? {};
    if (input.url !== undefined || !current) {
      const checked = await checkUrl(input.url);
      if (checked.reason) return { error: checked.reason };
      ({ url, host } = checked);
    }

    const { settings, error } = normalizeSettings({
      ...(input.frequency !== undefined && { frequency: input.frequency }),
      ...(input.time !== undefined && { time: input.time }),
      ...(input.timezone !== undefined && { timezone: input.timezone }),
      ...(input.day !== undefined && { day: input.day }),
      ...(input.month !== undefined && { month: input.month }),
    }, current);
    if (error) return { error };

    return {
      name, url, host, settings,
      owner: owner ?? current?.owner ?? null,
      recipients: recipients ?? current?.recipients ?? [],
      locale: input.locale ?? current?.locale ?? 'fr',
      active: input.active ?? current?.active ?? true,
      startsAt, endsAt,
    };
  }

  const ownedSchedule = (req, id) => {
    const schedule = schedules.getById(id);
    return schedule && owns(req, schedule.clientId) ? schedule : null;
  };

  router.get('/schedules', staff, (req, res) => {
    if (req.query.owner !== undefined && parseOwner(req.query.owner) === null) return res.status(400).json({ error: 'invalid_owner' });
    res.json({ items: schedules.list({ clientId: isAdmin(req) ? undefined : req.client.id, owner: req.query.owner }) });
  });

  router.post('/schedules', staff, async (req, res) => {
    if (schedules.count(req.client.id) >= MAX_SCHEDULES_PER_CLIENT) return res.status(429).json({ error: 'too_many_schedules' });
    const { error, ...fields } = await readSchedule(req.body);
    if (error) return res.status(400).json({ error });
    res.status(201).json(schedules.create({ clientId: req.client.id, ...fields }));
  });

  router.get('/schedules/:id', staff, (req, res) => {
    const schedule = ownedSchedule(req, req.params.id);
    return schedule ? res.json(schedule) : res.status(404).json({ error: 'not_found' });
  });

  router.patch('/schedules/:id', staff, async (req, res) => {
    const current = ownedSchedule(req, req.params.id);
    if (!current) return res.status(404).json({ error: 'not_found' });
    const { error, ...fields } = await readSchedule(req.body, current);
    if (error) return res.status(400).json({ error });
    res.json(schedules.update(current.id, fields));
  });

  router.delete('/schedules/:id', staff, (req, res) => {
    const schedule = ownedSchedule(req, req.params.id);
    if (!schedule || !schedules.remove(schedule.id)) return res.status(404).json({ error: 'not_found' });
    res.json({ ok: true });
  });

  // POST /v1/schedules/:id/run — runs it now (the report is e-mailed like any run of the schedule).
  router.post('/schedules/:id/run', staff, (req, res) => {
    const schedule = ownedSchedule(req, req.params.id);
    if (!schedule) return res.status(404).json({ error: 'not_found' });
    if (store.isFull()) return res.status(507).json({ error: 'storage_full' });
    const scan = scheduler.runOne(schedule, { kind: 'manual' });
    res.status(202).json({ id: scan.id, token: scan.token, status: scan.status, position: store.position(scan) });
  });

  return router;
}
