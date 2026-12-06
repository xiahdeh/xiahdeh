import { randomBytes } from 'node:crypto';

export const FREQUENCIES = Object.freeze(['daily', 'weekly', 'monthly', 'yearly']);
export const DEFAULT_TIMEZONE = 'Europe/Paris';
const DEFAULT_TIME = '08:00';
const TIME_PATTERN = /^([01]\d|2[0-3]):([0-5]\d)$/;
const ID_PATTERN = /^[0-9a-f]{32}$/;
const MAX_DAY = 28; // monthly and yearly runs stay valid in every month

export const isScheduleId = value => typeof value === 'string' && ID_PATTERN.test(value);

const partsFormatters = new Map();
function partsOf(ms, timeZone) {
  if (!partsFormatters.has(timeZone)) {
    partsFormatters.set(timeZone, new Intl.DateTimeFormat('en-US', {
      timeZone, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric',
    }));
  }
  const p = Object.fromEntries(partsFormatters.get(timeZone).formatToParts(new Date(ms)).map(({ type, value }) => [type, Number(value)]));
  return { year: p.year, month: p.month, day: p.day, hour: p.hour, minute: p.minute, second: p.second };
}

export const isValidTimezone = timeZone => {
  if (typeof timeZone !== 'string' || timeZone.length > 64) return false;
  try { partsOf(0, timeZone); return true; } catch { return false; }
};

/** Offset of `timeZone` from UTC at the instant `ms`, in milliseconds. */
function offsetAt(ms, timeZone) {
  const p = partsOf(ms, timeZone);
  return Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second) - Math.floor(ms / 1000) * 1000;
}

/** Start (00:00) of the day that contains ms, in 	imeZone, as an instant. */
export function startOfDay(ms, timeZone = DEFAULT_TIMEZONE) {
  const { year, month, day } = partsOf(ms, timeZone);
  return zonedToUtc({ year, month, day, hour: 0, minute: 0 }, timeZone);
}

/** The instant at which the wall clock of `timeZone` reads the given date and time. */
function zonedToUtc({ year, month, day, hour, minute }, timeZone) {
  const guess = Date.UTC(year, month - 1, day, hour, minute);
  const first = guess - offsetAt(guess, timeZone);
  return guess - offsetAt(first, timeZone); // second pass: the offset may differ across a daylight-saving change
}

/**
 * Next run strictly after `fromMs`, in the schedule's time zone.
 * daily: every day · weekly: `day` 1 (Monday) to 7 (Sunday) · monthly: `day` 1 to 28 · yearly: `day` and `month`.
 */
export function nextRunAt({ frequency, atTime = DEFAULT_TIME, day, month, timezone = DEFAULT_TIMEZONE }, fromMs) {
  const [hour, minute] = atTime.split(':').map(Number);
  const now = partsOf(fromMs, timezone);
  const at = date => zonedToUtc({ ...date, hour, minute }, timezone);
  const addDays = ({ year, month: m, day: d }, n) => {
    const date = new Date(Date.UTC(year, m - 1, d + n));
    return { year: date.getUTCFullYear(), month: date.getUTCMonth() + 1, day: date.getUTCDate() };
  };
  const today = { year: now.year, month: now.month, day: now.day };

  if (frequency === 'daily') {
    return [today, addDays(today, 1)].map(at).find(t => t > fromMs);
  }
  if (frequency === 'weekly') {
    for (let i = 0; i <= 7; i++) {
      const date = addDays(today, i);
      const isoWeekday = new Date(Date.UTC(date.year, date.month - 1, date.day)).getUTCDay() || 7;
      if (isoWeekday === day && at(date) > fromMs) return at(date);
    }
  }
  if (frequency === 'monthly') {
    for (let i = 0; i <= 1; i++) {
      const date = { year: now.year + Math.floor((now.month - 1 + i) / 12), month: ((now.month - 1 + i) % 12) + 1, day };
      if (at(date) > fromMs) return at(date);
    }
  }
  if (frequency === 'yearly') {
    for (let i = 0; i <= 1; i++) {
      const date = { year: now.year + i, month, day };
      if (at(date) > fromMs) return at(date);
    }
  }
  return null;
}

/** Row → API shape. */
export function toSchedule(row) {
  if (!row) return null;
  return {
    id: row.id,
    clientId: row.client_id,
    owner: row.owner,
    name: row.name,
    url: row.url,
    host: row.host,
    frequency: row.frequency,
    time: row.at_time,
    day: row.day,
    month: row.month,
    timezone: row.timezone,
    recipients: JSON.parse(row.recipients),
    locale: row.locale,
    active: row.active === 1,
    nextRunAt: row.next_run_at,
    lastRunAt: row.last_run_at,
    lastScanId: row.last_scan_id,
    startsAt: row.starts_at,
    endsAt: row.ends_at,
    createdAt: row.created_at,
  };
}

/**
 * Checks the settings of a schedule (all of them for a creation, the given ones for an update) and returns them
 * completed with their defaults: monthly, on the 1st, at 08:00, Paris time. Returns `{ error }` for the first problem.
 */
export function normalizeSettings(input, current = null) {
  const merged = { ...(current ?? { frequency: 'monthly', time: DEFAULT_TIME, timezone: DEFAULT_TIMEZONE, day: 1, month: null }), ...input };
  if (!FREQUENCIES.includes(merged.frequency)) return { error: 'invalid_frequency' };
  if (typeof merged.time !== 'string' || !TIME_PATTERN.test(merged.time)) return { error: 'invalid_time' };
  if (!isValidTimezone(merged.timezone)) return { error: 'invalid_timezone' };

  let { day, month } = merged;
  if (merged.frequency === 'daily') {
    day = null; month = null;
  } else if (merged.frequency === 'weekly') {
    month = null;
    if (!Number.isInteger(day) || day < 1 || day > 7) return { error: 'invalid_day' };
  } else {
    if (!Number.isInteger(day) || day < 1 || day > MAX_DAY) return { error: 'invalid_day' };
    if (merged.frequency === 'monthly') {
      month = null;
    } else if (!Number.isInteger(month) || month < 1 || month > 12) {
      return { error: 'invalid_month' };
    }
  }
  return { settings: { frequency: merged.frequency, time: merged.time, timezone: merged.timezone, day, month } };
}

export function createScheduleStore({ db, now = Date.now }) {
  const q = {
    insert: db.prepare(`INSERT INTO schedules (id, client_id, owner, name, url, host, frequency, at_time, day, month, timezone, recipients, locale, active, starts_at, ends_at, next_run_at, created_at)
                        VALUES (@id, @client, @owner, @name, @url, @host, @frequency, @time, @day, @month, @timezone, @recipients, @locale, @active, @startsAt, @endsAt, @next, @created)`),
    update: db.prepare(`UPDATE schedules SET name = @name, url = @url, host = @host, frequency = @frequency, at_time = @time, day = @day, month = @month,
                        timezone = @timezone, recipients = @recipients, locale = @locale, active = @active, starts_at = @startsAt, ends_at = @endsAt, next_run_at = @next WHERE id = @id`),
    byId: db.prepare('SELECT * FROM schedules WHERE id = ?'),
    remove: db.prepare('DELETE FROM schedules WHERE id = ?'),
    due: db.prepare('SELECT * FROM schedules WHERE active = 1 AND next_run_at <= ? ORDER BY next_run_at LIMIT 20'),
    ran: db.prepare('UPDATE schedules SET last_run_at = ?, last_scan_id = ?, next_run_at = ? WHERE id = ?'),
    skipped: db.prepare('UPDATE schedules SET next_run_at = ? WHERE id = ?'),
    count: db.prepare('SELECT COUNT(*) AS n FROM schedules WHERE client_id = ?'),
    hasPendingScan: db.prepare("SELECT 1 FROM scans WHERE schedule_id = ? AND status IN ('queued', 'running') LIMIT 1"),
  };

  // The first run is the first occurrence at or after the start, the last one the last occurrence at or before the end; after it, no more runs.
  const nextFor = ({ startsAt = null, endsAt = null, ...settings }, active, from = now()) => {
    if (!active) return null;
    const next = nextRunAt({ ...settings, atTime: settings.time }, Math.max(from, (startsAt ?? 0) - 1));
    return next !== null && (endsAt === null || next <= endsAt) ? next : null;
  };
  const row = ({ settings, name, url, host, recipients, locale, active, startsAt = null, endsAt = null }) => ({
    name, url, host, ...settings, recipients: JSON.stringify(recipients), locale, active: active ? 1 : 0, startsAt, endsAt, next: nextFor({ ...settings, startsAt, endsAt }, active),
  });

  return {
    count: clientId => q.count.get(clientId).n,
    getById: id => (isScheduleId(id) ? toSchedule(q.byId.get(id)) : null),

    /** `clientId` restricts the list to one client; `owner` to one owner of that client. */
    list({ clientId, owner } = {}) {
      const where = [];
      const args = [];
      if (clientId) { where.push('client_id = ?'); args.push(clientId); }
      if (owner) { where.push('owner = ?'); args.push(owner); }
      const clause = where.length ? `WHERE ${where.join(' AND ')}` : '';
      return db.prepare(`SELECT * FROM schedules ${clause} ORDER BY created_at DESC`).all(...args).map(toSchedule);
    },

    create({ clientId, owner = null, name, url, host, settings, recipients = [], locale = 'fr', active = true, startsAt = null, endsAt = null }) {
      const id = randomBytes(16).toString('hex');
      q.insert.run({ id, client: clientId, owner, created: now(), ...row({ settings, name, url, host, recipients, locale, active, startsAt, endsAt }) });
      return toSchedule(q.byId.get(id));
    },

    /** Replaces the editable fields; the next run is recomputed from now. */
    update(id, { name, url, host, settings, recipients, locale, active, startsAt, endsAt }) {
      q.update.run({ id, ...row({ settings, name, url, host, recipients, locale, active, startsAt, endsAt }) });
      return toSchedule(q.byId.get(id));
    },

    remove: id => isScheduleId(id) && Number(q.remove.run(id).changes) > 0,

    due: () => q.due.all(now()).map(toSchedule),

    /** Records a run and plans the next one after `from`. */
    markRan(schedule, scanId, from = now()) {
      q.ran.run(from, scanId, nextFor(schedule, schedule.active, from), schedule.id);
    },

    /** A round that was not run (storage full, previous scan still waiting): only plans the next occurrence. */
    markSkipped(schedule, from = now()) {
      q.skipped.run(nextFor(schedule, schedule.active, from), schedule.id);
    },

    hasPendingScan: id => q.hasPendingScan.get(id) !== undefined,
  };
}

const TICK_MS = 30_000;

/**
 * Starts the scans that are due: every 30 s it queues one scan per due schedule (kind "schedule", lowest
 * priority after visitors and manual scans). A schedule whose previous scan is still waiting is skipped for
 * this round so a slow VPS never piles scans up; a run missed while the engine was down is made up once.
 */
export function createScheduler({ schedules, store, queue, log, now = Date.now }) {
  let timer = null;

  function runOne(schedule, { kind = 'schedule' } = {}) {
    const scan = store.create({
      url: schedule.url, host: schedule.host, kind, clientId: schedule.clientId, locale: schedule.locale,
      owner: schedule.owner, recipients: schedule.recipients, scheduleId: schedule.id,
    });
    schedules.markRan(schedule, scan.id, now());
    queue.poke();
    return scan;
  }

  function tick() {
    for (const schedule of schedules.due()) {
      try {
        if (store.isFull() || schedules.hasPendingScan(schedule.id)) {
          schedules.markSkipped(schedule, now());
          continue;
        }
        runOne(schedule);
      } catch (err) {
        log.error('planning en échec', { scheduleId: schedule.id, error: err.message });
      }
    }
  }

  return {
    tick,
    runOne,
    start() {
      timer = setInterval(tick, TICK_MS);
      timer.unref();
      tick();
    },
    stop: () => clearInterval(timer),
  };
}
