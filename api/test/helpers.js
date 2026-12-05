import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { openDatabase } from '../src/db.js';
import { createClientStore } from '../src/clients.js';
import { createScanStore } from '../src/scans.js';

/** In-memory engine: a store plus an admin client (with a webhook) that owns the scans created through `addScan`. */
export function makeStore({ maxStorageBytes = 5 * 1024 ** 3, now } = {}) {
  const dataDir = mkdtempSync(join(tmpdir(), 'xiahdeh-test-'));
  const db = openDatabase(':memory:');
  const store = createScanStore({ db, dataDir, maxStorageBytes, dbFile: ':memory:', now });
  const clients = createClientStore({ db, now });
  const owner = clients.create({ name: 'test-admin', role: 'admin', webhookUrl: 'https://wp.example/hook' });
  return { db, store, clients, dataDir, clientId: owner.client.id, apiKey: owner.apiKey, webhookSecret: owner.webhookSecret };
}

/** Queues a scan owned by the context's client. */
export const addScan = (ctx, host, kind = 'public', extra = {}) =>
  ctx.store.create({ url: `https://${host}/`, host, kind, clientId: ctx.clientId, email: 'a@b.fr', locale: 'fr', consent: true, ...extra });

export const sampleReport = (quality = 80) => ({
  schema: 2,
  scores: { quality, responsibility: 70, accessibility: 70, sobriety: 70, performance: 80, efficiency: 80, visibility: 80, security: 90, stability: 90, conformity: 90 },
});

export const testConfig = Object.freeze({
  version: 'test',
  maxConcurrentScans: 1,
  toolTimeoutMs: 1000,
  psiApiKey: '',
  appOrigin: '',
});

export const silentLog = { error() {}, warn() {}, info() {}, debug() {} };
