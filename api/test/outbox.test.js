import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createOutbox, signPayload } from '../src/outbox.js';
import { makeStore, silentLog } from './helpers.js';

const scanOf = clientId => ({ id: 'a'.repeat(32), token: 'b'.repeat(32), clientId, url: 'https://x.example/', host: 'x.example', kind: 'public', status: 'done', email: 'a@b.fr', locale: 'fr', scores: { quality: 80 }, error: null, finishedAt: 1 });

function setup({ now, fetchImpl } = {}) {
  const ctx = makeStore();
  const outbox = createOutbox({ db: ctx.db, clients: ctx.clients, log: silentLog, now, fetchImpl });
  return { ...ctx, outbox, scan: scanOf(ctx.clientId) };
}

test('signPayload : HMAC stable lié à l\'horodatage et au corps', () => {
  const a = signPayload('secret', 1, '{"a":1}');
  assert.match(a, /^sha256=[0-9a-f]{64}$/);
  assert.equal(a, signPayload('secret', 1, '{"a":1}'));
  assert.notEqual(a, signPayload('secret', 2, '{"a":1}'));
  assert.notEqual(a, signPayload('secret', 1, '{"a":2}'));
  assert.notEqual(a, signPayload('autre', 1, '{"a":1}'));
});

test('livraison réussie : webhook et secret du client, signature valide, événement délivré', async () => {
  const calls = [];
  const { outbox, scan, webhookSecret } = setup({ fetchImpl: async (url, init) => { calls.push({ url, init }); return { ok: true, status: 200 }; } });
  outbox.enqueue('scan.finished', scan);
  assert.equal(outbox.pendingCount(), 1);
  await outbox.deliverDue();

  assert.equal(outbox.pendingCount(), 0);
  const { url, init } = calls[0];
  assert.equal(url, 'https://wp.example/hook');
  assert.equal(init.redirect, 'error');
  assert.equal(init.headers['x-xiahdeh-signature'], signPayload(webhookSecret, init.headers['x-xiahdeh-timestamp'], init.body));
  const body = JSON.parse(init.body);
  assert.equal(body.token, scan.token);
  for (const hidden of ['id', 'clientId']) assert.equal(hidden in body, false, hidden);
});

test('échec : nouvel essai planifié avec délai croissant, rien n\'est perdu', async () => {
  let t = 1_000_000;
  let ok = false;
  const { db, outbox, scan } = setup({ now: () => t, fetchImpl: async () => (ok ? { ok: true } : { ok: false, status: 503 }) });
  outbox.enqueue('scan.finished', scan);

  await outbox.deliverDue();
  assert.equal(outbox.pendingCount(), 1);
  await outbox.deliverDue(); // trop tôt : pas de nouvel essai
  assert.equal(db.prepare('SELECT attempts FROM events').get().attempts, 1);

  t += 31_000; ok = true;
  await outbox.deliverDue();
  assert.equal(outbox.pendingCount(), 0);
  assert.equal(db.prepare('SELECT state FROM events').get().state, 'delivered');
});

test('abandon après 7 jours', async () => {
  let t = 1_000_000;
  const { db, outbox, scan } = setup({ now: () => t, fetchImpl: async () => ({ ok: false, status: 500 }) });
  outbox.enqueue('scan.failed', scan);
  t += 8 * 24 * 3600_000;
  await outbox.deliverDue();
  assert.equal(db.prepare('SELECT state FROM events').get().state, 'abandoned');
});

test('client sans webhook : aucun événement stocké', () => {
  const { clients, outbox, scan } = setup();
  const { client } = clients.create({ name: 'sans-webhook', role: 'client' });
  outbox.enqueue('scan.finished', { ...scan, clientId: client.id });
  assert.equal(outbox.pendingCount(), 0);
});

test('client révoqué avant la livraison : événement abandonné sans appel réseau', async () => {
  let called = false;
  const { db, clients, outbox, scan } = setup({ fetchImpl: async () => { called = true; return { ok: true }; } });
  outbox.enqueue('scan.finished', scan);
  clients.revoke('test-admin');
  await outbox.deliverDue();
  assert.equal(called, false);
  assert.deepEqual({ ...db.prepare('SELECT state, last_error FROM events').get() }, { state: 'abandoned', last_error: 'webhook_unavailable' });
});
