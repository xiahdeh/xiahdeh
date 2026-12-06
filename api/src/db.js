import { DatabaseSync } from 'node:sqlite';
import { mkdirSync } from 'node:fs';
import { dirname } from 'node:path';

export const SCORE_KEYS = Object.freeze([
  'quality', 'responsibility', 'accessibility', 'sobriety', 'performance',
  'efficiency', 'visibility', 'security', 'stability', 'conformity',
]);

// Scores live in indexed columns so lists, history graphs and comparisons never
// have to open the gzip report files.
const scoreColumns = SCORE_KEYS.map(k => `score_${k} INTEGER`).join(',\n    ');

const MIGRATIONS = [
  `
  -- API clients: one row per consumer (the Laravel site, another site, a third party).
  -- Keys are stored as SHA-256 digests only; the webhook secret must stay readable to sign payloads.
  CREATE TABLE clients (
    id             TEXT PRIMARY KEY,
    name           TEXT NOT NULL UNIQUE,
    role           TEXT NOT NULL CHECK (role IN ('public','client','admin')),
    key_hash       TEXT NOT NULL UNIQUE,
    webhook_url    TEXT,
    webhook_secret TEXT,
    created_at     INTEGER NOT NULL,
    revoked_at     INTEGER
  );

  CREATE TABLE scans (
    id          TEXT PRIMARY KEY,
    token       TEXT NOT NULL UNIQUE,
    client_id   TEXT NOT NULL REFERENCES clients(id),
    url         TEXT NOT NULL,
    host        TEXT NOT NULL,
    kind        TEXT NOT NULL CHECK (kind IN ('public','manual','schedule','bulk')),
    priority    INTEGER NOT NULL,
    status      TEXT NOT NULL CHECK (status IN ('queued','running','done','error')),
    progress    INTEGER NOT NULL DEFAULT 0,
    steps       TEXT NOT NULL DEFAULT '{}',
    attempts    INTEGER NOT NULL DEFAULT 0,
    run_after   INTEGER NOT NULL,
    email       TEXT,
    locale      TEXT NOT NULL DEFAULT 'fr',
    consent_at  INTEGER,
    error       TEXT,
    pinned      INTEGER NOT NULL DEFAULT 0,
    size_bytes  INTEGER NOT NULL DEFAULT 0,
    created_at  INTEGER NOT NULL,
    started_at  INTEGER,
    finished_at INTEGER,
    ${scoreColumns}
  );
  CREATE INDEX scans_queue   ON scans (status, priority, created_at);
  CREATE INDEX scans_host    ON scans (host, created_at);
  CREATE INDEX scans_created ON scans (created_at);
  CREATE INDEX scans_client  ON scans (client_id, created_at);

  CREATE TABLE events (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    type            TEXT NOT NULL,
    client_id       TEXT NOT NULL,
    scan_id         TEXT NOT NULL,
    payload         TEXT NOT NULL,
    attempts        INTEGER NOT NULL DEFAULT 0,
    next_attempt_at INTEGER NOT NULL,
    state           TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','delivered','abandoned')),
    last_error      TEXT,
    created_at      INTEGER NOT NULL
  );
  CREATE INDEX events_due ON events (state, next_attempt_at);
  `,
  `
  -- Scans can be canceled, belong to an opaque owner of the calling client (e.g. a user of the site), carry
  -- the e-mail addresses that receive their report and may come from a schedule. SQLite cannot change a CHECK
  -- constraint: the table is rebuilt.
  CREATE TABLE scans_new (
    id          TEXT PRIMARY KEY,
    token       TEXT NOT NULL UNIQUE,
    client_id   TEXT NOT NULL REFERENCES clients(id),
    url         TEXT NOT NULL,
    host        TEXT NOT NULL,
    kind        TEXT NOT NULL CHECK (kind IN ('public','manual','schedule','bulk')),
    priority    INTEGER NOT NULL,
    status      TEXT NOT NULL CHECK (status IN ('queued','running','done','error','canceled')),
    progress    INTEGER NOT NULL DEFAULT 0,
    steps       TEXT NOT NULL DEFAULT '{}',
    attempts    INTEGER NOT NULL DEFAULT 0,
    run_after   INTEGER NOT NULL,
    email       TEXT,
    locale      TEXT NOT NULL DEFAULT 'fr',
    consent_at  INTEGER,
    error       TEXT,
    pinned      INTEGER NOT NULL DEFAULT 0,
    size_bytes  INTEGER NOT NULL DEFAULT 0,
    created_at  INTEGER NOT NULL,
    started_at  INTEGER,
    finished_at INTEGER,
    ${scoreColumns},
    owner       TEXT,
    recipients  TEXT NOT NULL DEFAULT '[]',
    schedule_id TEXT
  );
  INSERT INTO scans_new (id, token, client_id, url, host, kind, priority, status, progress, steps, attempts, run_after, email, locale,
                         consent_at, error, pinned, size_bytes, created_at, started_at, finished_at, ${SCORE_KEYS.map(k => `score_${k}`).join(', ')})
    SELECT id, token, client_id, url, host, kind, priority, status, progress, steps, attempts, run_after, email, locale,
           consent_at, error, pinned, size_bytes, created_at, started_at, finished_at, ${SCORE_KEYS.map(k => `score_${k}`).join(', ')}
    FROM scans;
  DROP TABLE scans;
  ALTER TABLE scans_new RENAME TO scans;
  CREATE INDEX scans_queue    ON scans (status, priority, created_at);
  CREATE INDEX scans_host     ON scans (host, created_at);
  CREATE INDEX scans_created  ON scans (created_at);
  CREATE INDEX scans_client   ON scans (client_id, created_at);
  CREATE INDEX scans_owner    ON scans (client_id, owner, created_at);
  CREATE INDEX scans_schedule ON scans (schedule_id);

  -- Recurring scans. "owner" is the same opaque reference as on scans. The next run is computed by the scheduler.
  CREATE TABLE schedules (
    id          TEXT PRIMARY KEY,
    client_id   TEXT NOT NULL REFERENCES clients(id),
    owner       TEXT,
    name        TEXT NOT NULL,
    url         TEXT NOT NULL,
    host        TEXT NOT NULL,
    frequency   TEXT NOT NULL CHECK (frequency IN ('daily','weekly','monthly','yearly')),
    at_time     TEXT NOT NULL DEFAULT '08:00',
    day         INTEGER,
    month       INTEGER,
    timezone    TEXT NOT NULL DEFAULT 'Europe/Paris',
    recipients  TEXT NOT NULL DEFAULT '[]',
    locale      TEXT NOT NULL DEFAULT 'fr',
    active      INTEGER NOT NULL DEFAULT 1,
    next_run_at INTEGER,
    last_run_at INTEGER,
    last_scan_id TEXT,
    created_at  INTEGER NOT NULL
  );
  CREATE INDEX schedules_due    ON schedules (active, next_run_at);
  CREATE INDEX schedules_client ON schedules (client_id, owner);
  CREATE INDEX schedules_host   ON schedules (host);
  `,
  `
  -- Calls made to the AI per day and per model (the free quota is counted per model and per day).
  CREATE TABLE ai_usage (
    day   TEXT NOT NULL,
    model TEXT NOT NULL,
    calls INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (day, model)
  );
  `,
  `
  -- The AI call counter was dropped in favour of a limit on the scans started per day (see scans.js).
  DROP TABLE ai_usage;
  CREATE INDEX scans_started ON scans (started_at);
  `,
  `
  -- Version of the engine that made the scan (shown as a tag next to its date), and the index of a series of scans of one address.
  ALTER TABLE scans ADD COLUMN engine_version TEXT;
  CREATE INDEX scans_series ON scans (client_id, url, finished_at);
  `,
  `
  -- Running total of the time the finished scans took (start of the last attempt to the end). A row of its own, because the purge of old
  -- scans must not change the average: it is meant to be quoted, and to be right over every scan ever made.
  CREATE TABLE scan_totals (
    id         INTEGER PRIMARY KEY CHECK (id = 1),
    done_count INTEGER NOT NULL,
    total_ms   INTEGER NOT NULL
  );
  INSERT INTO scan_totals (id, done_count, total_ms)
    SELECT 1, COUNT(*), COALESCE(SUM(finished_at - started_at), 0) FROM scans
    WHERE status = 'done' AND started_at IS NOT NULL AND finished_at >= started_at;
  `,
  `
  -- The scans of one bulk request share a batch id: a client can wait for the whole list before it reports (one e-mail, not one per scan).
  ALTER TABLE scans ADD COLUMN batch TEXT;
  CREATE INDEX scans_batch ON scans (batch);
  `,
  `
  -- A schedule can begin at a date and time and stop at another one (milliseconds; null = no limit).
  ALTER TABLE schedules ADD COLUMN starts_at INTEGER;
  ALTER TABLE schedules ADD COLUMN ends_at INTEGER;
  `,
];

/** Runs `fn` inside a transaction; rolls back on any throw. */
export function transaction(db, fn) {
  db.exec('BEGIN IMMEDIATE');
  try {
    const result = fn();
    db.exec('COMMIT');
    return result;
  } catch (err) {
    db.exec('ROLLBACK');
    throw err;
  }
}

export function openDatabase(file) {
  if (file !== ':memory:') mkdirSync(dirname(file), { recursive: true });
  const db = new DatabaseSync(file);
  db.exec('PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL; PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');

  const current = db.prepare('PRAGMA user_version').get().user_version;
  for (let v = current; v < MIGRATIONS.length; v++) {
    transaction(db, () => {
      db.exec(MIGRATIONS[v]);
      db.exec(`PRAGMA user_version = ${v + 1}`);
    });
  }
  return db;
}
