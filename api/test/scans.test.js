import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { join } from 'node:path';
import { createScanStore, MAX_ATTEMPTS, toPublicScan } from '../src/scans.js';
import { addScan, makeStore, sampleReport } from './helpers.js';

test('claimNext : priorité puis FIFO, un seul scan à la fois', () => {
  let t = 1000;
  const ctx = makeStore({ now: () => t++ });
  const { store } = ctx;
  const bulk = addScan(ctx, 'bulk.example', 'bulk');
  const visitor = addScan(ctx, 'visitor.example', 'public');
  const manual = addScan(ctx, 'manual.example', 'manual');

  assert.equal(store.claimNext(1).id, visitor.id);
  assert.equal(store.claimNext(1), null, 'plafond de concurrence');
  assert.equal(store.getById(visitor.id).status, 'running');
  assert.equal(store.getById(visitor.id).attempts, 1);

  store.fail(visitor.id, 'x'); // repasse en file avec délai
  assert.equal(store.claimNext(1).id, manual.id);
  assert.notEqual(bulk.id, manual.id);
});

test('claimNext : jamais deux scans du même hôte en parallèle', () => {
  const ctx = makeStore();
  const a = addScan(ctx, 'same.example');
  addScan(ctx, 'same.example');
  const other = addScan(ctx, 'other.example');
  assert.equal(ctx.store.claimNext(2).id, a.id);
  assert.equal(ctx.store.claimNext(2).id, other.id);
});

test('fail : 3 nouvelles tentatives après 1, 5 puis 10 min, puis erreur définitive', () => {
  let t = 1_000_000;
  const ctx = makeStore({ now: () => t });
  const { store } = ctx;
  const scan = addScan(ctx, 'retry.example');
  const delays = [60_000, 300_000, 600_000];
  assert.equal(MAX_ATTEMPTS, 4);

  for (const delay of delays) {
    store.claimNext(1);
    assert.deepEqual(store.fail(scan.id, 'boom'), { willRetry: true });
    t += delay - 1;
    assert.equal(store.claimNext(1), null, 'pas avant le délai');
    t += 1;
  }
  assert.equal(store.claimNext(1).id, scan.id);
  assert.deepEqual(store.fail(scan.id, 'boom'), { willRetry: false });
  const failed = store.getById(scan.id);
  assert.equal(failed.status, 'error');
  assert.equal(failed.error, 'boom');
});

test('complete : écrit un rapport gzip relisible et indexe les scores', async () => {
  const ctx = makeStore();
  const { store, dataDir } = ctx;
  const scan = addScan(ctx, 'done.example');
  store.claimNext(1);
  assert.equal(await store.complete(scan.id, sampleReport(77)), true);

  const done = store.getById(scan.id);
  assert.equal(done.status, 'done');
  assert.equal(done.progress, 100);
  assert.equal(done.scores.quality, 77);
  assert.ok(done.sizeBytes > 0);
  assert.deepEqual((await store.readReport(scan.id)).scores.quality, 77);
  assert.ok(existsSync(join(dataDir, 'reports', `${scan.id}.json.gz`)));

  assert.equal(await store.remove(scan.id), true);
  assert.equal(await store.readReport(scan.id), null);
});

test('complete : un scan supprimé pendant son exécution ne laisse aucun fichier', async () => {
  const ctx = makeStore();
  const { store, dataDir } = ctx;
  const scan = addScan(ctx, 'gone.example');
  store.claimNext(1);
  await store.remove(scan.id);
  assert.equal(await store.complete(scan.id, sampleReport()), false);
  assert.equal(existsSync(join(dataDir, 'reports', `${scan.id}.json.gz`)), false);
});

test('identifiants : refus des valeurs non hexadécimales (path traversal)', async () => {
  const { store } = makeStore();
  assert.equal(store.getById('../../etc/passwd'), null);
  assert.equal(await store.remove('../x'), false);
  await assert.rejects(store.readReport('../x'));
});

test('recoverInterrupted : les scans « running » repartent en file', () => {
  const ctx = makeStore();
  const scan = addScan(ctx, 'crash.example');
  ctx.store.claimNext(1);
  assert.equal(ctx.store.recoverInterrupted(), 1);
  assert.equal(ctx.store.getById(scan.id).status, 'queued');
});

test('enforceQuota : purge les plus anciens jusqu\'à 80 % du plafond, seuls les épinglés sont protégés', async () => {
  let t = 1000;
  const ctx = makeStore({ maxStorageBytes: 1000, now: () => t++ });
  const { db, store } = ctx;
  const finish = async (host, size) => {
    const scan = addScan(ctx, host);
    store.claimNext(1);
    await store.complete(scan.id, sampleReport());
    db.prepare('UPDATE scans SET size_bytes = ? WHERE id = ?').run(size, scan.id);
    return scan;
  };

  const oldest = await finish('a.example', 400);
  const pinned = await finish('b.example', 400); // plus ancien que les deux suivants, mais épinglé
  store.setPinned(pinned.id, true);
  const middle = await finish('c.example', 400); // seul scan de son site : pas de protection particulière
  const newest = await finish('a.example', 400);

  assert.equal(store.isFull(), true); // 1600 > 1000, cible 800
  const result = await store.enforceQuota();
  assert.equal(result.purged, 2);
  assert.equal(result.freedBytes, 800);
  for (const gone of [oldest, middle]) assert.equal(store.getById(gone.id), null);
  for (const kept of [pinned, newest]) assert.ok(store.getById(kept.id), 'conservé');
  assert.equal(store.isFull(), false);
});

test('durations : moyenne de tous les scans terminés, inchangée par la purge des anciens', async () => {
  let t = 1000;
  const ctx = makeStore({ maxStorageBytes: 1000, now: () => t });
  const { db, store } = ctx;
  assert.deepEqual(store.durations(), { completed: 0, averageMs: null, totalMs: 0 });

  const finish = async (host, took) => {
    const scan = addScan(ctx, host);
    store.claimNext(1);
    t += took;
    await store.complete(scan.id, sampleReport());
    db.prepare('UPDATE scans SET size_bytes = 600 WHERE id = ?').run(scan.id);
    return scan;
  };
  const first = await finish('a.example', 40_000);
  await finish('b.example', 80_000);
  const failed = addScan(ctx, 'c.example');
  store.claimNext(1);
  t += 5_000;
  store.cancel?.(failed.id);

  assert.deepEqual(store.durations(), { completed: 2, averageMs: 60_000, totalMs: 120_000 });
  await store.enforceQuota();
  assert.equal(store.getById(first.id), null, 'le plus ancien est purgé');
  assert.deepEqual(store.durations(), { completed: 2, averageMs: 60_000, totalMs: 120_000 });
});

test('toPublicScan : ni identifiant interne, ni propriétaire, ni e-mail', () => {
  const ctx = makeStore();
  const scan = addScan(ctx, 'public.example', 'public', { batch: 'd'.repeat(32) });
  const view = toPublicScan(ctx.db.prepare('SELECT * FROM scans WHERE id = ?').get(scan.id));
  assert.equal(view.token, scan.token);
  for (const hidden of ['id', 'clientId', 'email', 'kind', 'batch']) assert.equal(hidden in view, false, hidden);
});

test('list : recherche avec caractères spéciaux échappés', () => {
  const ctx = makeStore();
  addScan(ctx, 'a-b.example');
  addScan(ctx, 'other.example');
  assert.equal(ctx.store.list({ q: 'a-b' }).total, 1);
  assert.equal(ctx.store.list({ q: '%' }).total, 0);
  assert.equal(ctx.store.list({ q: '_' }).total, 0);
});

test('list : la recherche trouve aussi les propriétaires donnés (qOwners)', () => {
  const ctx = makeStore();
  addScan(ctx, 'mine.example', 'manual', { owner: '7' });
  addScan(ctx, 'other.example', 'manual', { owner: '8' });
  assert.equal(ctx.store.list({ q: 'alice' }).total, 0);
  assert.deepEqual(ctx.store.list({ q: 'alice', qOwners: ['7'] }).items.map(scan => scan.host), ['mine.example']);
  assert.equal(ctx.store.list({ q: 'other', qOwners: ['7'] }).total, 2);
});

test('list : filtrée par client', () => {
  const ctx = makeStore();
  const other = ctx.clients.create({ name: 'autre-client', role: 'client' }).client;
  addScan(ctx, 'mine.example');
  addScan(ctx, 'theirs.example', 'manual', { clientId: other.id });
  assert.equal(ctx.store.list().total, 2);
  assert.deepEqual(ctx.store.list({ clientId: other.id }).items.map(s => s.host), ['theirs.example']);
});

test('limite quotidienne : au-delà, les scans en attente patientent jusqu\'au lendemain (heure de Paris)', () => {
  let now = Date.parse('2026-12-10T10:00:00Z');
  const ctx = makeStore({ now: () => now });
  const limited = createScanStore({ db: ctx.db, dataDir: ctx.dataDir, maxStorageBytes: 5 * 1024 ** 3, dbFile: ':memory:', maxScansPerDay: 2, now: () => now });
  const make = host => limited.create({ url: `https://${host}/`, host, kind: 'public', clientId: ctx.clientId, email: 'a@b.fr', consent: true });
  const [a, b, c, d] = ['a.example', 'b.example', 'c.example', 'd.example'].map(make);

  assert.equal(limited.claimNext(10).id, a.id);
  assert.equal(limited.claimNext(10).id, b.id);
  assert.equal(limited.claimNext(10), null, 'la limite du jour est atteinte');
  assert.equal(limited.startedToday(), 2);
  assert.deepEqual([limited.stats().startedToday, limited.stats().dailyLimit], [2, 2]);
  assert.equal(limited.getById(c.id).status, 'queued', 'le scan attend, il n\'est pas refusé');

  // Une relance d'un scan déjà démarré aujourd'hui ne compte pas deux fois.
  limited.fail(a.id, 'x');
  assert.equal(limited.startedToday(), 2);

  now = Date.parse('2026-12-10T22:30:00Z');   // 23:30 à Paris : toujours le même jour
  assert.equal(limited.claimNext(10), null);
  now = Date.parse('2026-12-10T23:30:00Z');   // 00:30 à Paris : lendemain
  assert.equal(limited.claimNext(10).id, a.id, 'la relance de a (attente de 1 min écoulée) passe d\'abord');
  assert.equal(limited.claimNext(10).id, c.id);
  assert.equal(limited.claimNext(10), null, 'd attend le surlendemain : la limite du nouveau jour est déjà atteinte');
  assert.equal(limited.getById(d.id).status, 'queued');
});

test('limite quotidienne à 0 : pas de limite', () => {
  const ctx = makeStore();
  const unlimited = createScanStore({ db: ctx.db, dataDir: ctx.dataDir, maxStorageBytes: 5 * 1024 ** 3, dbFile: ':memory:', maxScansPerDay: 0 });
  for (const host of ['a.example', 'b.example', 'c.example']) unlimited.create({ url: `https://${host}/`, host, kind: 'manual', clientId: ctx.clientId });
  assert.ok([1, 2, 3].every(() => unlimited.claimNext(10)));
});
