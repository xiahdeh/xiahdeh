import { join, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const pkg = JSON.parse(readFileSync(new URL('../package.json', import.meta.url), 'utf8'));

function int(name, env, fallback, { min = 1, max = Number.MAX_SAFE_INTEGER } = {}) {
  const raw = env[name];
  if (raw === undefined || raw === '') return fallback;
  const n = Number(raw);
  if (!Number.isInteger(n) || n < min || n > max) {
    throw new Error(`${name} doit être un entier entre ${min} et ${max} (reçu « ${raw} »)`);
  }
  return n;
}

/**
 * Builds the frozen configuration from an env-like object. API clients, their
 * keys and their webhooks live in the database (see `bin/clients.js`), so the
 * environment only carries tool keys and tuning.
 */
export function loadConfig(env = process.env) {
  const dataDir = resolve(env.DATA_DIR || './data');
  return Object.freeze({
    version:           pkg.version,
    port:              int('PORT', env, 3001, { max: 65535 }),
    logLevel:          ['error', 'warn', 'info', 'debug'].includes(env.LOG_LEVEL) ? env.LOG_LEVEL : 'info',
    psiApiKey:         (env.PSI_API_KEY || '').trim(), // a stray \r from a Windows-edited .env would invalidate the key
    appOrigin:         (env.APP_ORIGIN || '').trim(),
    browserPath:       (env.BROWSER_PATH || '').trim(), // Chromium to use instead of the one Playwright installed (development)
    geminiApiKey:      (env.GEMINI_API_KEY || '').trim(), // empty: the Opquast rules that need an AI reading stay undecided
    geminiModel:       (env.GEMINI_MODEL || 'gemini-3.1-flash-lite').trim(),
    geminiFallbackModel: (env.GEMINI_FALLBACK_MODEL || '').trim(), // used when the first model stays busy (429 / 5xx)
    maxScansPerDay:    int('MAX_SCANS_PER_DAY', env, 100, { min: 0, max: 100000 }), // scans started per day (Paris time), 0 = no limit; the others wait for tomorrow
    dataDir,
    dbFile:            join(dataDir, 'engine.db'),
    maxStorageBytes:   int('MAX_STORAGE_GB', env, 5) * 1024 ** 3,
    maxConcurrentScans: int('MAX_CONCURRENT_SCANS', env, 1, { max: 4 }),
    toolTimeoutMs:     int('TOOL_TIMEOUT_S', env, 90, { max: 300 }) * 1000,
  });
}
