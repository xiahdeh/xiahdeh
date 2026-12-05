import { createHmac } from 'node:crypto';

const POLL_MS = 5_000;
const GIVE_UP_AFTER_MS = 7 * 24 * 3600_000;
const KEEP_DONE_MS = 30 * 24 * 3600_000;
const MAX_BACKOFF_MS = 6 * 3600_000;
const REQUEST_TIMEOUT_MS = 60_000; // the receiver may print a PDF before it answers

/** `sha256=<hex>` of `<timestamp>.<body>` — the receiver recomputes it and rejects stale timestamps. */
export function signPayload(secret, timestamp, body) {
  return `sha256=${createHmac('sha256', secret).update(`${timestamp}.${body}`).digest('hex')}`;
}

/**
 * Durable event outbox. Events (scan finished / failed / canceled) are stored first, then
 * delivered to the owning client's webhook, signed, with exponential backoff, so
 * a client outage never loses a notification. The target URL and secret are read
 * from the client record at delivery time (set by the operator with
 * `bin/clients.js`, never by an API caller), so rotating them applies at once.
 */
export function createOutbox({ db, clients, log, now = Date.now, fetchImpl = fetch }) {
  const q = {
    insert: db.prepare('INSERT INTO events (type, client_id, scan_id, payload, next_attempt_at, created_at) VALUES (?, ?, ?, ?, ?, ?)'),
    due: db.prepare("SELECT * FROM events WHERE state = 'pending' AND next_attempt_at <= ? ORDER BY id LIMIT 20"),
    delivered: db.prepare("UPDATE events SET state = 'delivered', attempts = attempts + 1, last_error = NULL WHERE id = ?"),
    retry: db.prepare('UPDATE events SET attempts = attempts + 1, next_attempt_at = ?, last_error = ? WHERE id = ?'),
    abandon: db.prepare("UPDATE events SET state = 'abandoned', attempts = attempts + 1, last_error = ? WHERE id = ?"),
    purge: db.prepare("DELETE FROM events WHERE state != 'pending' AND created_at < ?"),
    pending: db.prepare("SELECT COUNT(*) AS n FROM events WHERE state = 'pending'"),
    batchOpen: db.prepare("SELECT COUNT(*) AS n FROM scans WHERE batch = ? AND status IN ('queued', 'running')"),
  };

  let timer = null;
  let delivering = false;
  let lastPurge = 0;

  function enqueue(type, scan) {
    if (!clients.webhookTarget(scan.clientId)) return;
    const t = now();
    const payload = {
      event: type,
      scanId: scan.id,
      token: scan.token,
      url: scan.url,
      host: scan.host,
      kind: scan.kind,
      status: scan.status,
      email: scan.email,
      recipients: scan.recipients,
      owner: scan.owner,
      scheduleId: scan.scheduleId,
      batch: scan.batch,
      batchOpen: scan.batch ? q.batchOpen.get(scan.batch).n : 0, // 0 on the last event of a list: the moment to report on the whole list
      locale: scan.locale,
      scores: scan.scores,
      error: scan.error,
      finishedAt: scan.finishedAt,
    };
    q.insert.run(type, scan.clientId, scan.id, JSON.stringify(payload), t, t);
  }

  async function deliver(event) {
    const target = clients.webhookTarget(event.client_id);
    if (!target) {
      q.abandon.run('webhook_unavailable', event.id); // client revoked or webhook removed since the event was stored
      return;
    }
    const timestamp = Math.floor(now() / 1000);
    const body = event.payload;
    try {
      const res = await fetchImpl(target.url, {
        method: 'POST',
        redirect: 'error',
        headers: {
          'content-type': 'application/json',
          'x-xiahdeh-event': event.type,
          'x-xiahdeh-event-id': String(event.id),
          'x-xiahdeh-timestamp': String(timestamp),
          'x-xiahdeh-signature': signPayload(target.secret, timestamp, body),
        },
        body,
        signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      q.delivered.run(event.id);
    } catch (err) {
      const message = String(err.message || err).slice(0, 300);
      if (now() - event.created_at > GIVE_UP_AFTER_MS) {
        q.abandon.run(message, event.id);
        log.error('webhook abandonné', { eventId: event.id, scanId: event.scan_id, error: message });
        return;
      }
      const delay = Math.min(30_000 * 2 ** event.attempts, MAX_BACKOFF_MS);
      q.retry.run(now() + delay, message, event.id);
      log.warn('webhook en échec, nouvel essai planifié', { eventId: event.id, attempts: event.attempts + 1, error: message });
    }
  }

  async function deliverDue() {
    if (delivering) return;
    delivering = true;
    try {
      for (const event of q.due.all(now())) await deliver(event);
      if (now() - lastPurge > 6 * 3600_000) {
        lastPurge = now();
        q.purge.run(now() - KEEP_DONE_MS);
      }
    } finally {
      delivering = false;
    }
  }

  return {
    enqueue,
    deliverDue,
    pendingCount: () => q.pending.get().n,
    start() {
      timer = setInterval(() => deliverDue().catch(err => log.error('outbox', { error: err.message })), POLL_MS);
      timer.unref();
    },
    stop() {
      clearInterval(timer);
    },
  };
}
