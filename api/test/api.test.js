import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createApp } from '../src/app.js';
import { createScheduleStore, createScheduler } from '../src/schedules.js';
import { makeStore, silentLog } from './helpers.js';

let server;
let base;
let ctx;
let aborted;
let events;
let pdfBehaviour;
const keys = {};

const call = (path, { method = 'GET', body, key = keys.admin } = {}) =>
  fetch(`${base}${path}`, {
    method,
    headers: { ...(key ? { 'x-api-key': key } : {}), ...(body !== undefined ? { 'content-type': 'application/json' } : {}) },
    body: body === undefined ? undefined : typeof body === 'string' ? body : JSON.stringify(body),
  });

before(async () => {
  ctx = makeStore();
  keys.admin = ctx.apiKey;
  keys.public = ctx.clients.create({ name: 'site-public', role: 'public' }).apiKey;
  keys.otherPublic = ctx.clients.create({ name: 'autre-public', role: 'public' }).apiKey;
  keys.client = ctx.clients.create({ name: 'client-a', role: 'client' }).apiKey;
  keys.otherClient = ctx.clients.create({ name: 'client-b', role: 'client' }).apiKey;

  aborted = [];
  const queue = { poke() {}, abort: id => aborted.push(id) }; // the worker is covered by queue.test.js
  events = [];
  const outbox = { pendingCount: () => 0, enqueue: (type, scan) => events.push({ type, id: scan.id }) };
  const schedules = createScheduleStore({ db: ctx.db });
  const scheduler = createScheduler({ schedules, store: ctx.store, queue, log: silentLog });
  pdfBehaviour = async html => Buffer.from(`%PDF-fake ${html.length}`);
  const renderPdf = html => pdfBehaviour(html);
  server = createApp({ store: ctx.store, schedules, scheduler, clients: ctx.clients, queue, outbox, renderPdf, log: silentLog }).listen(0);
  await new Promise(resolve => server.once('listening', resolve));
  base = `http://127.0.0.1:${server.address().port}`;
});

after(() => server.close());

// Literal public IPs keep these tests offline (no DNS lookup).
const visitor = { url: 'http://8.8.8.8/', email: 'Visiteur@Example.com', consent: true };
const post = (path, body, key) => call(path, { method: 'POST', body, key });

test('/health est public', async () => {
  const res = await call('/health', { key: null });
  assert.equal(res.status, 200);
  assert.deepEqual(await res.json(), { ok: true });
});

test('/v1 exige une clé valide ; l\'ancien préfixe /v2 n\'existe pas', async () => {
  assert.equal((await call('/v1/me', { key: null })).status, 401);
  assert.equal((await call('/v1/me', { key: 'x'.repeat(40) })).status, 401);
  const me = await (await call('/v1/me', { key: keys.public })).json();
  assert.match(me.id, /^[0-9a-f]{32}$/);
  assert.deepEqual({ name: me.name, role: me.role }, { name: 'site-public', role: 'public' });
  assert.match(me.version, /^\d{4}\.\d{2}\.\d{2}(\.\d+)?$/);
  assert.equal((await call('/v2/me')).status, 404);
});

test('une clé révoquée est refusée aussitôt', async () => {
  const { apiKey } = ctx.clients.create({ name: 'ephemere', role: 'client' });
  assert.equal((await call('/v1/me', { key: apiKey })).status, 200);
  ctx.clients.revoke('ephemere');
  assert.equal((await call('/v1/me', { key: apiKey })).status, 401);
});

test('droits par rôle : public, client et admin', async () => {
  const forbidden = [
    ['public', 'GET', '/v1/scans'], ['public', 'GET', '/v1/queue'], ['public', 'GET', '/v1/stats'], ['public', 'POST', '/v1/scans/bulk'],
    ['client', 'GET', '/v1/queue'], ['client', 'GET', '/v1/stats'], ['client', 'POST', '/v1/scans/bulk'],
  ];
  for (const [role, method, path] of forbidden) {
    assert.equal((await call(path, { method, body: method === 'POST' ? { urls: ['http://1.1.1.1/'] } : undefined, key: keys[role] })).status, 403, `${role} ${method} ${path}`);
  }
  for (const [method, path] of [['POST', `/v1/scans/${'a'.repeat(32)}/pin`], ['POST', `/v1/scans/${'a'.repeat(32)}/cancel`], ['GET', '/v1/schedules'], ['POST', '/v1/schedules']]) {
    assert.equal((await call(path, { method, body: method === 'POST' ? {} : undefined, key: keys.public })).status, 403, `public ${method} ${path}`);
  }
  assert.equal((await call('/v1/scans', { key: keys.client })).status, 200);
  assert.equal((await call('/v1/queue')).status, 200);
});

test('création publique : e-mail et consentement obligatoires', async () => {
  const create = (body, key = keys.public) => post('/v1/scans', body, key);
  assert.equal((await create({ ...visitor, email: undefined })).status, 400);
  assert.equal((await create({ ...visitor, consent: false })).status, 400);
  assert.equal((await create({ ...visitor, email: 'pas-un-mail' })).status, 400);
  assert.equal((await create({ ...visitor, locale: 'de' })).status, 400);
  assert.equal((await create('{oops')).status, 400);
});

test('création : refus des URL internes (SSRF)', async () => {
  for (const url of ['http://127.0.0.1/', 'http://169.254.169.254/', 'http://localhost/', 'file:///etc/passwd', 'http://8.8.8.8:8080/']) {
    assert.equal((await post('/v1/scans', { ...visitor, url }, keys.public)).status, 400, url);
  }
});

test('cycle public : création, vue publique sans donnée interne, isolation, suppression par l\'admin', async () => {
  const created = await post('/v1/scans', visitor, keys.public);
  assert.equal(created.status, 202);
  const { id, token, status, position } = await created.json();
  assert.equal(status, 'queued');
  assert.equal(position, 0);
  assert.equal(ctx.store.getById(id).email, 'visiteur@example.com');
  assert.equal(ctx.store.getById(id).kind, 'public', 'le type est décidé par le serveur, pas par l\'appelant');

  const pub = await (await call(`/v1/public/${token}`, { key: keys.public })).json();
  assert.equal(pub.scan.token, token);
  assert.equal(pub.report, null);
  for (const hidden of ['id', 'clientId', 'email', 'kind']) assert.equal(hidden in pub.scan, false, hidden);

  assert.equal((await call(`/v1/public/${token}`, { key: keys.otherPublic })).status, 404, 'un autre client public ne voit pas ce scan');
  assert.equal((await call(`/v1/public/${token}`)).status, 200, 'l\'admin voit tout');
  assert.equal((await call(`/v1/public/${id}`, { key: keys.public })).status, 404, 'l\'id interne n\'ouvre pas la vue publique');
  assert.equal((await call('/v1/public/zzz', { key: keys.public })).status, 404);
  assert.equal((await call(`/v1/scans/${id}`, { key: keys.public })).status, 403, 'le rôle public ne lit pas la vue interne');

  assert.equal((await call(`/v1/scans/${id}`, { method: 'DELETE' })).status, 200);
  assert.equal((await call(`/v1/scans/${id}`)).status, 404);
  assert.equal((await call('/v1/scans/..%2F..%2Fx', { method: 'DELETE' })).status, 404);
});

test('limite de scans en attente par e-mail', async () => {
  const spam = { ...visitor, email: 'spam@example.com' };
  for (let i = 0; i < 3; i++) assert.equal((await post('/v1/scans', spam, keys.public)).status, 202);
  assert.equal((await post('/v1/scans', spam, keys.public)).status, 429);
});

test('un client voit et supprime seulement ses scans ; l\'admin voit tout', async () => {
  const { id } = await (await post('/v1/scans', { url: 'http://9.9.9.9/' }, keys.client)).json();
  assert.equal(ctx.store.getById(id).kind, 'manual');
  assert.equal(ctx.store.getById(id).email, null, 'e-mail facultatif pour un client');

  assert.equal((await call(`/v1/scans/${id}`, { key: keys.client })).status, 200);
  assert.equal((await call(`/v1/scans/${id}`, { key: keys.otherClient })).status, 404);
  assert.equal((await call(`/v1/scans/${id}`, { method: 'DELETE', key: keys.otherClient })).status, 404);

  const ownList = await (await call('/v1/scans', { key: keys.client })).json();
  assert.deepEqual(ownList.items.map(s => s.id), [id]);
  assert.equal((await (await call('/v1/scans', { key: keys.otherClient })).json()).total, 0);
  assert.ok((await (await call('/v1/scans')).json()).total > 1);

  assert.equal((await call(`/v1/scans/${id}`, { method: 'DELETE', key: keys.client })).status, 200);
});

test('import en masse (admin) : acceptés et rejetés détaillés, doublons ignorés', async () => {
  const res = await post('/v1/scans/bulk', { urls: ['http://1.1.1.1/', 'http://1.1.1.1/', 'http://10.0.0.1/', 'n\'importe quoi'] });
  assert.equal(res.status, 202);
  const body = await res.json();
  assert.equal(body.accepted.length, 1);
  assert.deepEqual(body.rejected.map(r => r.reason).sort(), ['invalid_url', 'invalid_url']);
  assert.equal(ctx.store.getById(body.accepted[0].id).kind, 'bulk');
  assert.match(body.batch, /^[0-9a-f]{32}$/);
  assert.equal(ctx.store.getById(body.accepted[0].id).batch, body.batch);
  assert.equal((await post('/v1/scans/bulk', { urls: [] })).status, 400);
  assert.equal((await post('/v1/scans/bulk', { urls: ['http://1.1.1.1/'], recipients: ['pas une adresse'] })).status, 400);
});

test('liste lancée en masse : le filtre batch la retrouve, et annuler sa dernière analyse en attente la clôt', async () => {
  const body = await (await post('/v1/scans/bulk', { urls: ['http://1.1.1.1/', 'http://1.0.0.1/'] })).json();
  const [first, second] = body.accepted.map(s => s.id);
  const listed = await (await call(`/v1/scans?batch=${body.batch}`)).json();
  assert.deepEqual(listed.items.map(s => s.id).sort(), [first, second].sort());
  assert.equal((await (await call('/v1/scans?batch=pas-un-identifiant&limit=5')).json()).total > 2, true, 'un filtre invalide est ignoré');
  assert.equal(ctx.store.batchOpen(body.batch), 2);

  events.length = 0;
  assert.equal((await post(`/v1/scans/${first}/cancel`, {})).status, 200);
  assert.deepEqual(events, [], "une analyse reste en attente : la liste n'est pas close");
  assert.equal((await post(`/v1/scans/${second}/cancel`, {})).status, 200);
  assert.deepEqual(events, [{ type: 'scan.canceled', id: second }]);
  assert.equal(ctx.store.batchOpen(body.batch), 0);
});

test('liste : pagination bornée et filtre de statut validé', async () => {
  const list = await (await call('/v1/scans?limit=1000&offset=-5')).json();
  assert.ok(list.items.length <= 100);
  assert.equal((await call('/v1/scans?status=hack')).status, 400);
});

test('épinglage : le propriétaire ou l\'admin, jamais un autre client', async () => {
  const { id } = await (await post('/v1/scans', { url: 'http://9.9.9.9/' }, keys.client)).json();
  assert.equal((await post(`/v1/scans/${id}/pin`, { pinned: 'oui' })).status, 400);
  assert.equal((await post(`/v1/scans/${id}/pin`, { pinned: true }, keys.otherClient)).status, 404);
  assert.equal((await post(`/v1/scans/${id}/pin`, { pinned: true }, keys.client)).status, 200);
  assert.equal(ctx.store.getById(id).pinned, true);
  assert.equal((await post(`/v1/scans/${id}/pin`, { pinned: false })).status, 200, 'l\'admin aussi');
  assert.equal(ctx.store.getById(id).pinned, false);
});

test('annulation : en file ou en cours, par le propriétaire ou l\'admin ; refusée une fois terminé', async () => {
  const { id } = await (await post('/v1/scans', { url: 'http://9.9.9.9/' }, keys.client)).json();
  assert.equal((await post(`/v1/scans/${id}/cancel`, {}, keys.otherClient)).status, 404);
  assert.equal((await post(`/v1/scans/${id}/cancel`, {}, keys.client)).status, 200);
  assert.equal(ctx.store.getById(id).status, 'canceled');
  assert.ok(aborted.includes(id), 'le worker est prévenu');
  assert.equal((await post(`/v1/scans/${id}/cancel`, {}, keys.client)).status, 409, 'déjà annulé');

  ctx.db.prepare("UPDATE scans SET status = 'done' WHERE id = ?").run(id);
  assert.equal((await post(`/v1/scans/${id}/cancel`, {})).status, 409, 'terminé');
  assert.equal((await post(`/v1/scans/${'z'.repeat(32)}/cancel`, {})).status, 404);
});

test('annulation par le visiteur avec son jeton', async () => {
  const { token } = await (await post('/v1/scans', { ...visitor, email: 'annule@example.com' }, keys.public)).json();
  assert.equal((await post(`/v1/public/${token}/cancel`, {}, keys.otherPublic)).status, 404);
  assert.equal((await post(`/v1/public/${token}/cancel`, {}, keys.public)).status, 200);
  assert.equal((await call(`/v1/public/${token}`, { key: keys.public })).status, 200);
  assert.equal((await (await call(`/v1/public/${token}`, { key: keys.public })).json()).scan.status, 'canceled');
  assert.equal((await post(`/v1/public/${token}/cancel`, {}, keys.public)).status, 409);
});

test('suppression d\'un scan en cours : annulé d\'abord pour que le worker s\'arrête', async () => {
  const { id } = await (await post('/v1/scans', { url: 'http://9.9.9.9/' })).json();
  ctx.db.prepare("UPDATE scans SET status = 'running' WHERE id = ?").run(id);
  assert.equal((await call(`/v1/scans/${id}`, { method: 'DELETE' })).status, 200);
  assert.ok(aborted.includes(id));
  assert.equal(ctx.store.getById(id), null);
});

test('propriétaire et destinataires : réservés aux clients, validés, filtrables', async () => {
  const create = body => post('/v1/scans', { url: 'http://9.9.9.9/', ...body }, keys.client);
  assert.equal((await create({ owner: 'user 1' })).status, 400);
  assert.equal((await create({ recipients: ['pas-un-mail'] })).status, 400);
  assert.equal((await create({ recipients: Array(11).fill('a@b.fr') })).status, 400);
  assert.equal((await post('/v1/scans', { ...visitor, owner: 'u1' }, keys.public)).status, 400);
  assert.equal((await post('/v1/scans', { ...visitor, recipients: ['a@b.fr'] }, keys.public)).status, 400);

  const { id } = await (await create({ owner: 'user-7', recipients: ['A@b.fr', 'a@b.fr', 'c@d.fr'] })).json();
  const scan = ctx.store.getById(id);
  assert.equal(scan.owner, 'user-7');
  assert.deepEqual(scan.recipients, ['a@b.fr', 'c@d.fr'], 'normalisés et dédoublonnés');

  const mine = await (await call('/v1/scans?owner=user-7', { key: keys.client })).json();
  assert.deepEqual(mine.items.map(s => s.id), [id]);
  assert.equal((await call('/v1/scans?owner=%20x', { key: keys.client })).status, 400);
});

test('liste : filtres de statut multiples, épinglés, type', async () => {
  const { id } = await (await post('/v1/scans', { url: 'http://9.9.9.9/' }, keys.otherClient)).json();
  const list = path => call(path, { key: keys.otherClient }).then(r => r.json());
  assert.equal((await list('/v1/scans?status=queued,running')).total, 1);
  assert.equal((await list('/v1/scans?status=done,error')).total, 0);
  assert.equal((await list('/v1/scans?pinned=1')).total, 0);
  await post(`/v1/scans/${id}/pin`, { pinned: true }, keys.otherClient);
  assert.equal((await list('/v1/scans?pinned=1')).total, 1);
  assert.equal((await list('/v1/scans?kind=manual')).total, 1);
  assert.equal((await call('/v1/scans?status=queued,hack')).status, 400);
  assert.equal((await call('/v1/scans?kind=hack')).status, 400);
});

test('liste : plusieurs propriétaires ou types, et un client (ou tous les autres) pour l\'administrateur', async () => {
  const make = (kind, clientKey, owner) => ctx.store.create({ url: 'https://filtre.example/', host: 'filtre.example', kind, clientId: clientKey, owner });
  const idOf = async key => (await (await call('/v1/me', { key })).json()).id;
  const siteId = await idOf(keys.client);
  const apiId = await idOf(keys.otherClient);
  const publicId = await idOf(keys.public);
  const a = make('manual', siteId, '1');
  const b = make('schedule', siteId, '2');
  const c = make('manual', siteId, '3');
  const partner = make('manual', apiId, null);
  const visitorScan = make('public', publicId, null);
  const ids = async path => (await (await call(path)).json()).items.map(s => s.id).sort();

  assert.deepEqual(await ids('/v1/scans?owner=1,3&host=filtre.example'), [a.id, c.id].sort(), 'plusieurs propriétaires');
  assert.deepEqual(await ids('/v1/scans?kind=manual,schedule&host=filtre.example&client=' + siteId), [a.id, b.id, c.id].sort(), 'plusieurs types');
  assert.deepEqual(await ids(`/v1/scans?not_client=${siteId}&kind=manual,schedule,bulk&host=filtre.example`), [partner.id], 'l\'API : ni le site ni les visiteurs');
  assert.deepEqual(await ids('/v1/scans?kind=public&host=filtre.example'), [visitorScan.id], 'les visiteurs');
  assert.equal((await call('/v1/scans?owner=1,%20x')).status, 400);
  assert.equal((await call('/v1/scans?kind=manual,hack')).status, 400);
  assert.equal((await call('/v1/scans?client=pas-un-id')).status, 400);
  // a client that is not the admin never sees another client's scans, whatever it asks for
  const own = await (await call(`/v1/scans?client=${siteId}`, { key: keys.otherClient })).json();
  assert.ok(own.items.every(s => s.clientId === apiId));
});

test('analyse précédente : même client et même site, pour comparer avant/après', async () => {
  const { store, db } = ctx;
  const makeDone = async (host, finished, quality, extra = {}) => {
    const scan = store.create({ url: `https://${host}/`, host, kind: 'manual', clientId: ctx.clientId, ...extra });
    db.prepare("UPDATE scans SET status = 'running' WHERE id = ?").run(scan.id);
    await store.complete(scan.id, { schema: 2, scores: { quality } });
    db.prepare('UPDATE scans SET finished_at = ? WHERE id = ?').run(finished, scan.id);
    return scan.id;
  };
  const first = await makeDone('avantapres.example', 1000, 50);
  const second = await makeDone('avantapres.example', 2000, 70);
  await makeDone('autre.example', 1500, 10);

  const view = await (await call(`/v1/scans/${second}`)).json();
  assert.equal(view.previous.id, first);
  assert.equal(view.previous.scores.quality, 50);
  assert.equal((await (await call(`/v1/scans/${first}`)).json()).previous, null);
});

test('analyse précédente d\'un visiteur : seulement les siennes, sans identifiant', async () => {
  const { store, db } = ctx;
  const done = async (email, finished) => {
    const scan = store.create({ url: 'https://pub.example/', host: 'pub.example', kind: 'public', clientId: db.prepare("SELECT id FROM clients WHERE name = 'site-public'").get().id, email, consent: true });
    db.prepare("UPDATE scans SET status = 'running' WHERE id = ?").run(scan.id);
    await store.complete(scan.id, { schema: 2, scores: { quality: 60 } });
    db.prepare('UPDATE scans SET finished_at = ? WHERE id = ?').run(finished, scan.id);
    return scan;
  };
  await done('a@example.com', 1000);
  await done('b@example.com', 1500);
  const latest = await done('a@example.com', 2000);

  const view = await (await call(`/v1/public/${latest.token}`, { key: keys.public })).json();
  assert.deepEqual(Object.keys(view.previous).sort(), ['finishedAt', 'scores']);
  assert.equal(view.previous.finishedAt, 1000, 'pas le scan d\'un autre visiteur');
});

test('plannings : création avec valeurs par défaut, validation, isolation, modification, lancement immédiat', async () => {
  const create = (body, key = keys.client) => post('/v1/schedules', body, key);
  assert.equal((await create({ name: 'Sans url' })).status, 400);
  assert.equal((await create({ url: 'http://9.9.9.9/' })).status, 400, 'nom obligatoire');
  assert.equal((await create({ name: 'x', url: 'http://127.0.0.1/' })).status, 400, 'SSRF');
  assert.equal((await create({ name: 'x', url: 'http://9.9.9.9/', frequency: 'hourly' })).status, 400);
  assert.equal((await create({ name: 'x', url: 'http://9.9.9.9/', time: '25:00' })).status, 400);
  assert.equal((await create({ name: 'x', url: 'http://9.9.9.9/', timezone: 'Mars/Phobos' })).status, 400);
  assert.equal((await create({ name: 'x', url: 'http://9.9.9.9/', day: 31 })).status, 400);
  assert.equal((await create({ name: 'x', url: 'http://9.9.9.9/', frequency: 'yearly', day: 3 })).status, 400, 'mois obligatoire');

  const res = await create({ name: 'Client Dupont', url: 'http://9.9.9.9/', recipients: ['Pierre@Dupont.fr', 'marie@dupont.fr'], owner: 'user-1' });
  assert.equal(res.status, 201);
  const schedule = await res.json();
  assert.deepEqual([schedule.frequency, schedule.day, schedule.time, schedule.timezone, schedule.active], ['monthly', 1, '08:00', 'Europe/Paris', true]);
  assert.deepEqual(schedule.recipients, ['pierre@dupont.fr', 'marie@dupont.fr']);
  assert.ok(schedule.nextRunAt > Date.now());
  assert.equal(new Date(schedule.nextRunAt).getUTCDate() <= 2, true, 'le 1er du mois (à l\'heure de Paris)');

  assert.equal((await call(`/v1/schedules/${schedule.id}`, { key: keys.otherClient })).status, 404);
  assert.equal((await call('/v1/schedules?owner=user-1', { key: keys.client }).then(r => r.json())).items.length, 1);
  assert.equal((await call('/v1/schedules', { key: keys.otherClient }).then(r => r.json())).items.length, 0);

  const patched = await call(`/v1/schedules/${schedule.id}`, { method: 'PATCH', body: { frequency: 'weekly', day: 3, time: '06:30', active: false }, key: keys.client }).then(r => r.json());
  assert.deepEqual([patched.frequency, patched.day, patched.time, patched.active, patched.nextRunAt], ['weekly', 3, '06:30', false, null]);
  assert.equal((await call(`/v1/schedules/${schedule.id}`, { method: 'PATCH', body: { frequency: 'monthly', day: 40 }, key: keys.client })).status, 400);
  const startsAt = Date.now() + 86_400_000;
  const limited = await call(`/v1/schedules/${schedule.id}`, { method: 'PATCH', body: { startsAt, endsAt: startsAt + 7 * 86_400_000, active: true }, key: keys.client }).then(r => r.json());
  assert.deepEqual([limited.startsAt, limited.endsAt - limited.startsAt], [startsAt, 7 * 86_400_000]);
  assert.ok(limited.nextRunAt >= startsAt, 'rien avant le début');
  for (const body of [{ endsAt: startsAt - 1 }, { startsAt: 'demain' }, { endsAt: 12 }]) {
    assert.equal((await call(`/v1/schedules/${schedule.id}`, { method: 'PATCH', body, key: keys.client })).status, 400, JSON.stringify(body));
  }
  assert.equal((await call(`/v1/schedules/${schedule.id}`, { method: 'PATCH', body: { startsAt: null, endsAt: null }, key: keys.client }).then(r => r.json())).endsAt, null);

  const run = await post(`/v1/schedules/${schedule.id}/run`, {}, keys.client);
  assert.equal(run.status, 202);
  const scan = ctx.store.getById((await run.json()).id);
  assert.deepEqual([scan.scheduleId, scan.owner, scan.recipients, scan.kind], [schedule.id, 'user-1', ['pierre@dupont.fr', 'marie@dupont.fr'], 'manual']);
  assert.equal((await post(`/v1/schedules/${schedule.id}/run`, {}, keys.otherClient)).status, 404);

  assert.equal((await call(`/v1/schedules/${schedule.id}`, { method: 'DELETE', key: keys.otherClient })).status, 404);
  assert.equal((await call(`/v1/schedules/${schedule.id}`, { method: 'DELETE', key: keys.client })).status, 200);
});

test('PDF : réservé à l\'admin, HTML obligatoire, « busy » devient un 503 à réessayer', async () => {
  assert.equal((await post('/v1/pdf', { html: '<p>x</p>' }, keys.client)).status, 403);
  assert.equal((await post('/v1/pdf', { html: '<p>x</p>' }, keys.public)).status, 403);
  for (const body of [{}, { html: '' }, { html: 42 }, { html: 'x'.repeat(900_001) }]) {
    assert.equal((await post('/v1/pdf', body)).status, 400, JSON.stringify(body).slice(0, 40));
  }

  const ok = await post('/v1/pdf', { html: '<p>Bonjour</p>' });
  assert.equal(ok.status, 200);
  assert.match(ok.headers.get('content-type'), /application\/pdf/);
  assert.match(await ok.text(), /^%PDF-fake/);

  pdfBehaviour = async () => { throw Object.assign(new Error('occupé'), { code: 'busy' }); };
  const busy = await post('/v1/pdf', { html: '<p>x</p>' });
  assert.equal(busy.status, 503);
  assert.equal(busy.headers.get('retry-after'), '15');

  pdfBehaviour = async () => { throw new Error('chromium a planté'); };
  assert.equal((await post('/v1/pdf', { html: '<p>x</p>' })).status, 500);
});

test('historique : la série d\'une adresse ne contient que les analyses du même propriétaire (ou du même visiteur)', async () => {
  const { store, db } = ctx;
  const done = async (url, finished, quality, extra = {}) => {
    const host = new URL(url).hostname;
    const scan = store.create({ url, host, kind: 'manual', clientId: ctx.clientId, ...extra });
    db.prepare("UPDATE scans SET status = 'running' WHERE id = ?").run(scan.id);
    await store.complete(scan.id, { schema: 2, engineVersion: '2026.11.22.5', scores: { quality } });
    db.prepare('UPDATE scans SET finished_at = ? WHERE id = ?').run(finished, scan.id);
    return scan.id;
  };
  const url = 'https://serie.example/';
  const mine1 = await done(url, 1000, 40, { owner: 'u1' });
  const other = await done(url, 1500, 99, { owner: 'u2' });
  const mine2 = await done(url, 2000, 60, { owner: 'u1' });
  await done('https://serie.example/autre-page', 2500, 10, { owner: 'u1' });
  const mine3 = await done(url, 3000, 80, { owner: 'u1' });

  const view = await (await call(`/v1/scans/${mine2}`)).json();
  assert.deepEqual(view.history.map(h => h.id), [mine1, mine2, mine3], 'tous les passages de u1 sur cette adresse, du plus ancien au plus récent, y compris les suivants');
  assert.ok(!view.history.some(h => h.id === other), 'jamais l\'analyse d\'un autre utilisateur');
  assert.equal(view.previous.id, mine1);
  assert.equal(view.history[0].engineVersion, '2026.11.22.5');
  assert.equal(ctx.store.getById(mine1).engineVersion, '2026.11.22.5');

  const token = ctx.store.getById(mine3).token;
  const pub = await (await call(`/v1/public/${token}`)).json();
  assert.deepEqual(pub.history.map(h => Object.keys(h).sort().join()), Array(3).fill('engineVersion,finishedAt,scores,token'), 'la vue publique ne donne aucun identifiant interne');
});
