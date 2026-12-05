import { randomBytes } from 'node:crypto';
import { mkdir, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { statSync } from 'node:fs';
import { join } from 'node:path';
import { promisify } from 'node:util';
import { gunzip, gzip } from 'node:zlib';
import { SCORE_KEYS, transaction } from './db.js';
import { startOfDay } from './schedules.js';

const gzipAsync = promisify(gzip);
const gunzipAsync = promisify(gunzip);

// Scan kind → queue priority (lower runs first). The kind is derived by the server, never sent by a client.
export const KINDS = Object.freeze({ public: 10, manual: 20, schedule: 30, bulk: 40 });
const RETRY_DELAYS_MS = Object.freeze([60_000, 300_000, 600_000]); // 1 min, 5 min, 10 min
export const MAX_ATTEMPTS = RETRY_DELAYS_MS.length + 1;             // first run + 3 retries
const PURGE_TARGET_RATIO = 0.8;
const ID_PATTERN = /^[0-9a-f]{32}$/;

export const isScanId = value => typeof value === 'string' && ID_PATTERN.test(value);
const newId = () => randomBytes(16).toString('hex'); // 128 bits, used for both the internal id and the public token

const scoreColumns = SCORE_KEYS.map(k => `score_${k}`);

/** Row → API shape (internal view, includes the e-mail). */
export function toScan(row) {
  if (!row) return null;
  return {
    id: row.id,
    token: row.token,
    clientId: row.client_id,
    url: row.url,
    host: row.host,
    kind: row.kind,
    status: row.status,
    progress: row.progress,
    steps: JSON.parse(row.steps),
    attempts: row.attempts,
    email: row.email,
    recipients: JSON.parse(row.recipients),
    owner: row.owner,
    engineVersion: row.engine_version,
    scheduleId: row.schedule_id,
    batch: row.batch,
    locale: row.locale,
    pinned: row.pinned === 1,
    error: row.error,
    sizeBytes: row.size_bytes,
    createdAt: row.created_at,
    startedAt: row.started_at,
    finishedAt: row.finished_at,
    scores: Object.fromEntries(SCORE_KEYS.map(k => [k, row[`score_${k}`]])),
  };
}

/** Row → visitor-facing view: no internal id, owner, e-mail or kind. */
export function toPublicScan(row) {
  const scan = toScan(row);
  if (!scan) return null;
  const { id, clientId, email, recipients, owner, scheduleId, batch, kind, attempts, pinned, sizeBytes, ...visible } = scan;
  return visible;
}

export function createScanStore({ db, dataDir, maxStorageBytes, dbFile, maxScansPerDay = 0, now = Date.now }) {
  const reportsDir = join(dataDir, 'reports');
  const reportPath = id => {
    if (!isScanId(id)) throw new Error('Identifiant de scan invalide');
    return join(reportsDir, `${id}.json.gz`);
  };

  const q = {
    insert: db.prepare(`INSERT INTO scans (id, token, url, host, kind, client_id, priority, status, run_after, email, locale, consent_at, created_at,
                                           owner, recipients, schedule_id, batch)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'queued', ?, ?, ?, ?, ?, ?, ?, ?, ?)`),
    batchOpen: db.prepare("SELECT COUNT(*) AS n FROM scans WHERE batch = ? AND status IN ('queued', 'running')"),
    byId: db.prepare('SELECT * FROM scans WHERE id = ?'),
    byToken: db.prepare('SELECT * FROM scans WHERE token = ?'),
    running: db.prepare("SELECT COUNT(*) AS n FROM scans WHERE status = 'running'"),
    startedSince: db.prepare('SELECT COUNT(*) AS n FROM scans WHERE started_at >= ?'),
    // One scan per host at a time, then priority, then FIFO.
    next: db.prepare(`SELECT id FROM scans s WHERE status = 'queued' AND run_after <= ?
                      AND NOT EXISTS (SELECT 1 FROM scans r WHERE r.status = 'running' AND r.host = s.host)
                      ORDER BY priority, created_at LIMIT 1`),
    claim: db.prepare("UPDATE scans SET status = 'running', started_at = ?, attempts = attempts + 1, progress = 0, steps = '{}', error = NULL WHERE id = ?"),
    // Only a running scan is touched: one canceled or deleted meanwhile is left as it is.
    steps: db.prepare("UPDATE scans SET steps = ?, progress = ? WHERE id = ? AND status = 'running'"),
    done: db.prepare(`UPDATE scans SET status = 'done', progress = 100, finished_at = ?, size_bytes = ?, error = NULL, engine_version = ?,
                      ${scoreColumns.map(c => `${c} = ?`).join(', ')} WHERE id = ? AND status = 'running'`),
    // Only a scan that really started (it always has) counts: a missing start would count as zero seconds.
    addDuration: db.prepare(`UPDATE scan_totals SET done_count = done_count + 1, total_ms = total_ms + (SELECT finished_at - started_at FROM scans WHERE id = @id)
                             WHERE id = 1 AND EXISTS (SELECT 1 FROM scans WHERE id = @id AND started_at IS NOT NULL AND finished_at IS NOT NULL)`),
    totals: db.prepare('SELECT done_count, total_ms FROM scan_totals WHERE id = 1'),
    cancel: db.prepare("UPDATE scans SET status = 'canceled', finished_at = ?, error = NULL WHERE id = ? AND status IN ('queued', 'running')"),
    // A series = the finished scans of one address (same client) for one asker: the same owner for a signed-in user's scans, the
    // same e-mail for a visitor's. Nobody else's scan of that address ever shows up in it.
    series: db.prepare(`SELECT * FROM scans WHERE client_id = @client AND url = @url AND status = 'done'
                        AND COALESCE(owner, '') = @owner AND COALESCE(email, '') = @email ORDER BY finished_at DESC, created_at DESC LIMIT @limit`),    retry: db.prepare("UPDATE scans SET status = 'queued', run_after = ?, error = ?, progress = 0 WHERE id = ?"),
    error: db.prepare("UPDATE scans SET status = 'error', finished_at = ?, error = ? WHERE id = ?"),
    recover: db.prepare("UPDATE scans SET status = 'queued', run_after = ?, progress = 0 WHERE status = 'running'"),
    remove: db.prepare('DELETE FROM scans WHERE id = ?'),
    pin: db.prepare('UPDATE scans SET pinned = ? WHERE id = ?'),
    pendingForEmail: db.prepare("SELECT COUNT(*) AS n FROM scans WHERE email = ? AND status IN ('queued','running')"),
    position: db.prepare(`SELECT COUNT(*) AS n FROM scans s WHERE status IN ('queued','running')
                          AND (priority < @priority OR (priority = @priority AND created_at < @created) OR status = 'running')
                          AND id != @id`),
    counts: db.prepare('SELECT status, COUNT(*) AS n FROM scans GROUP BY status'),
    usedBytes: db.prepare('SELECT COALESCE(SUM(size_bytes), 0) AS n FROM scans'),
    // Oldest finished scans first; pinned scans and those of a site under follow-up (active schedule) are protected.
    purgeable: db.prepare(`SELECT id, size_bytes FROM scans s WHERE status IN ('done','error','canceled') AND pinned = 0
                           AND NOT EXISTS (SELECT 1 FROM schedules c WHERE c.active = 1 AND c.host = s.host)
                           ORDER BY created_at LIMIT 200`),
  };

  const usedBytes = () => {
    let dbSize = 0;
    try { dbSize = statSync(dbFile).size; } catch { /* in-memory database */ }
    return q.usedBytes.get().n + dbSize;
  };

  async function removeReportFile(id) {
    await rm(reportPath(id), { force: true });
  }

  return {
    /** Inserts a queued scan; returns the stored row mapped to the API shape. */
    create({ url, host, kind, clientId, email = null, locale = 'fr', consent = false, owner = null, recipients = [], scheduleId = null, batch = null }) {
      const id = newId();
      const t = now();
      q.insert.run(id, newId(), url, host, kind, clientId, KINDS[kind], t, email, locale, consent ? t : null, t, owner, JSON.stringify(recipients), scheduleId, batch);
      return toScan(q.byId.get(id));
    },

    /** A fresh id for a batch: the scans of one bulk request carry it. */
    newBatch: newId,

    /** Scans of the batch that are still waiting or running (a scan waiting for a retry counts): zero = the whole list is settled. */
    batchOpen: batch => q.batchOpen.get(batch).n,

    /** Stops a queued or running scan (it stays listed as canceled). False when it already finished. */
    cancel: id => isScanId(id) && Number(q.cancel.run(now(), id).changes) > 0,

    /**
     * Every finished scan of this scan's series (see `series`), oldest first, newest 100 at most, each as
     * `{ id, token, url, finishedAt, scores, engineVersion }`.
     */
    history(scan, limit = 100) {
      return q.series.all({ client: scan.clientId, url: scan.url, owner: scan.owner ?? '', email: scan.email ?? '', limit })
        .map(row => {
          const { id, token, url, finishedAt, scores, engineVersion } = toScan(row);
          return { id, token, url, finishedAt, scores, engineVersion };
        })
        .reverse();
    },

    /** The scan this one follows in its series, or null. */
    previous(scan) {
      const before = this.history(scan).filter(item => item.id !== scan.id && (item.finishedAt ?? 0) <= (scan.finishedAt ?? now()));
      return before.at(-1) ?? null;
    },

    getById: id => (isScanId(id) ? toScan(q.byId.get(id)) : null),
    getRowByToken: token => (isScanId(token) ? q.byToken.get(token) : null),
    pendingForEmail: email => q.pendingForEmail.get(email).n,

    /** Number of scans that will run before this one (running ones included). */
    position(scan) {
      return q.position.get({ id: scan.id, priority: KINDS[scan.kind], created: scan.createdAt }).n;
    },

    /** `clientId` restricts the list to one client's scans (omit it for the admin view), `notClientId` leaves one client's out; `statuses`, `owners` and `kinds` are lists. */
    list({ limit = 25, offset = 0, statuses, host, clientId, notClientId, owners, pinned, scheduleId, batch, kinds, q: search, qOwners } = {}) {
      const where = [];
      const args = [];
      if (clientId) { where.push('client_id = ?'); args.push(clientId); }
      if (notClientId) { where.push('client_id <> ?'); args.push(notClientId); }
      if (owners?.length) { where.push(`owner IN (${owners.map(() => '?').join(', ')})`); args.push(...owners); }
      if (statuses?.length) { where.push(`status IN (${statuses.map(() => '?').join(', ')})`); args.push(...statuses); }
      if (host) { where.push('host = ?'); args.push(host); }
      if (pinned) where.push('pinned = 1');
      if (scheduleId) { where.push('schedule_id = ?'); args.push(scheduleId); }
      if (batch) { where.push('batch = ?'); args.push(batch); }
      if (kinds?.length) { where.push(`kind IN (${kinds.map(() => '?').join(', ')})`); args.push(...kinds); }
      if (search) {
        where.push("(url LIKE ? ESCAPE '\\' OR COALESCE(email, '') LIKE ? ESCAPE '\\')");
        const like = `%${search.replace(/[\\%_]/g, '\\$&')}%`;
        args.push(like, like);
        // Owners whose name matched on the caller's side (`qOwners`) count too: the clause just built is widened with them.
        if (qOwners?.length) {
          where[where.length - 1] = `${where[where.length - 1].slice(0, -1)} OR owner IN (${qOwners.map(() => '?').join(', ')}))`;
          args.push(...qOwners);
        }
      }
      const clause = where.length ? `WHERE ${where.join(' AND ')}` : '';
      const total = db.prepare(`SELECT COUNT(*) AS n FROM scans ${clause}`).get(...args).n;
      const rows = db.prepare(`SELECT * FROM scans ${clause} ORDER BY created_at DESC LIMIT ? OFFSET ?`).all(...args, limit, offset);
      return { total, items: rows.map(toScan) };
    },

    /** Scans started since midnight (Paris time): what the daily limit counts. A retry of the same scan counts once. */
    startedToday: () => q.startedSince.get(startOfDay(now())).n,

    /**
     * Atomically moves the next eligible queued scan to `running`, or returns null. Once `maxScansPerDay` scans were started
     * today (0 = no limit), nothing starts until tomorrow: the queued scans wait, whoever asked for them.
     */
    claimNext(maxConcurrent) {
      return transaction(db, () => {
        if (q.running.get().n >= maxConcurrent) return null;
        if (maxScansPerDay > 0 && q.startedSince.get(startOfDay(now())).n >= maxScansPerDay) return null;
        const next = q.next.get(now());
        if (!next) return null;
        q.claim.run(now(), next.id);
        return toScan(q.byId.get(next.id));
      });
    },

    setSteps(id, steps) {
      const states = Object.values(steps);
      const progress = Math.round((states.filter(s => s === 'done').length / Math.max(states.length, 1)) * 100);
      q.steps.run(JSON.stringify(steps), Math.min(progress, 99), id);
    },

    /** Writes the gzip report (atomically) then flips the scan to `done`. False if the scan was deleted meanwhile. */
    async complete(id, report) {
      if (!q.byId.get(id)) return false;
      const file = reportPath(id);
      const data = await gzipAsync(JSON.stringify(report));
      await mkdir(reportsDir, { recursive: true });
      const tmp = `${file}.${process.pid}.tmp`;
      await writeFile(tmp, data);
      await rename(tmp, file);
      const updated = Number(q.done.run(now(), data.length, report.engineVersion ?? null, ...SCORE_KEYS.map(k => report.scores[k] ?? null), id).changes) > 0;
      if (updated) q.addDuration.run({ id });
      else await rm(file, { force: true }); // deleted while the report was being written
      return updated;
    },

    /** Re-queues with backoff while attempts remain, otherwise marks the scan as failed. */
    fail(id, message) {
      const row = q.byId.get(id);
      if (!row || row.status !== 'running') return { willRetry: false, ignored: true }; // canceled or deleted meanwhile
      const text = String(message).slice(0, 500);
      if (row.attempts < MAX_ATTEMPTS) {
        q.retry.run(now() + RETRY_DELAYS_MS[row.attempts - 1], text, id);
        return { willRetry: true };
      }
      q.error.run(now(), text, id);
      return { willRetry: false };
    },

    /** After a crash: scans left in `running` go back to the queue. */
    recoverInterrupted: () => Number(q.recover.run(now()).changes),

    async readReport(id) {
      try {
        return JSON.parse((await gunzipAsync(await readFile(reportPath(id)))).toString('utf8'));
      } catch (err) {
        if (err.code === 'ENOENT') return null;
        throw err;
      }
    },

    async remove(id) {
      if (!isScanId(id)) return false;
      const removed = Number(q.remove.run(id).changes) > 0;
      if (removed) await removeReportFile(id);
      return removed;
    },

    setPinned: (id, pinned) => Number(q.pin.run(pinned ? 1 : 0, id).changes) > 0,

    stats() {
      const byStatus = { queued: 0, running: 0, done: 0, error: 0, canceled: 0 };
      for (const { status, n } of q.counts.all()) byStatus[status] = n;
      return { ...byStatus, startedToday: q.startedSince.get(startOfDay(now())).n, dailyLimit: maxScansPerDay, storage: { usedBytes: usedBytes(), maxBytes: maxStorageBytes } };
    },

    /** How long scans take, over every scan ever finished (kept apart from the scans, so purging old ones does not change it). */
    durations() {
      const { done_count: completed, total_ms: totalMs } = q.totals.get();
      return { completed, averageMs: completed > 0 ? Math.round(totalMs / completed) : null, totalMs };
    },

    isFull: () => usedBytes() >= maxStorageBytes,

    /**
     * Over the cap → deletes the oldest finished, unpinned scans down to 80 % of
     * the cap. Returns what was purged.
     */
    async enforceQuota() {
      let used = usedBytes();
      const result = { purged: 0, freedBytes: 0 };
      if (used <= maxStorageBytes) return result;
      const target = maxStorageBytes * PURGE_TARGET_RATIO;
      while (used > target) {
        const batch = q.purgeable.all();
        if (!batch.length) break;
        for (const { id, size_bytes: size } of batch) {
          q.remove.run(id);
          await removeReportFile(id);
          used -= size;
          result.purged++;
          result.freedBytes += size;
          if (used <= target) break;
        }
      }
      return result;
    },
  };
}
