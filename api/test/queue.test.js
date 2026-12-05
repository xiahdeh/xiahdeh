import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createQueue } from '../src/queue.js';
import { createOutbox } from '../src/outbox.js';
import { addScan, makeStore, sampleReport, silentLog, testConfig } from './helpers.js';

const waitFor = async (predicate, ms = 3000) => {
  const end = Date.now() + ms;
  while (!predicate()) {
    if (Date.now() > end) throw new Error('timeout');
    await new Promise(r => setTimeout(r, 10));
  }
};

function setup(run) {
  const ctx = makeStore();
  const { db, store, clients } = ctx;
  const outbox = createOutbox({ db, clients, log: silentLog, fetchImpl: async () => ({ ok: true }) });
  const queue = createQueue({ store, outbox, run, stepIds: ['security_headers', 'psi_mobile'], config: testConfig, log: silentLog });
  const add = host => addScan(ctx, host);
  return { db, store, outbox, queue, add };
}

test('worker : exécute le scan, publie l\'événement scan.finished et la progression', async () => {
  const { store, outbox, queue, add, db } = setup(async (scan, { onStep }) => {
    onStep('security_headers', 'running');
    onStep('security_headers', 'done');
    return sampleReport(88);
  });
  const scan = add('ok.example');
  queue.start();
  await waitFor(() => store.getById(scan.id).status === 'done');
  await queue.stop();

  assert.equal(store.getById(scan.id).scores.quality, 88);
  assert.deepEqual(store.getById(scan.id).steps, { security_headers: 'done', psi_mobile: 'pending' }, 'toutes les étapes sont listées dès le départ');
  assert.equal(outbox.pendingCount(), 1);
  assert.equal(db.prepare('SELECT type FROM events').get().type, 'scan.finished');
});

test('worker : un échec est retenté 3 fois puis publie scan.failed seulement à la fin', async () => {
  let runs = 0;
  const { store, queue, add, db } = setup(async () => { runs++; throw new Error('PSI HTTP 500'); });
  const scan = add('ko.example');
  queue.start();
  await waitFor(() => runs === 1 && store.getById(scan.id).status === 'queued');
  assert.equal(db.prepare('SELECT COUNT(*) AS n FROM events').get().n, 0, 'pas d\'alerte tant qu\'il reste des essais');

  for (const expectedRuns of [2, 3]) {
    db.prepare('UPDATE scans SET run_after = 0').run(); // saute le backoff
    await waitFor(() => runs === expectedRuns && store.getById(scan.id).status === 'queued');
  }
  db.prepare('UPDATE scans SET run_after = 0').run();
  await waitFor(() => store.getById(scan.id).status === 'error');
  await queue.stop();

  assert.equal(runs, 4);
  assert.equal(db.prepare('SELECT type FROM events').get().type, 'scan.failed');
  assert.equal(store.getById(scan.id).error, 'PSI HTTP 500');
});

test('worker : respecte la concurrence maximale de 1', async () => {
  let active = 0;
  let maxActive = 0;
  const { store, queue, add } = setup(async () => {
    active++; maxActive = Math.max(maxActive, active);
    await new Promise(r => setTimeout(r, 40));
    active--;
    return sampleReport();
  });
  const ids = ['a.example', 'b.example', 'c.example'].map(h => add(h).id);
  queue.start();
  await waitFor(() => ids.every(id => store.getById(id).status === 'done'));
  await queue.stop();
  assert.equal(maxActive, 1);
});
