import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createScheduleStore, createScheduler, nextRunAt, normalizeSettings } from '../src/schedules.js';
import { addScan, makeStore, sampleReport, silentLog } from './helpers.js';

const paris = (iso, tz = 'Europe/Paris') => new Date(new Date(iso).getTime()).toLocaleString('sv-SE', { timeZone: tz }); // "2026-12-01 08:00:00"
const at = iso => Date.parse(iso);

test('nextRunAt : quotidien, à l\'heure locale de Paris (hiver UTC+1)', () => {
  const rule = { frequency: 'daily', atTime: '08:00', timezone: 'Europe/Paris' };
  assert.equal(paris(nextRunAt(rule, at('2026-12-10T05:00:00Z'))), '2026-12-10 08:00:00');
  assert.equal(paris(nextRunAt(rule, at('2026-12-10T07:00:00Z'))), '2026-12-11 08:00:00', 'déjà passé : demain');
  assert.equal(nextRunAt(rule, at('2026-12-10T07:00:00Z')), at('2026-12-11T07:00:00Z'));
});

test('nextRunAt : l\'heure d\'été est respectée (UTC+2)', () => {
  const rule = { frequency: 'daily', atTime: '08:00', timezone: 'Europe/Paris' };
  assert.equal(nextRunAt(rule, at('2026-07-10T00:00:00Z')), at('2026-07-10T06:00:00Z'));
  // Nuit du changement d'heure (29 mars 2026) : 08:00 le 29 est déjà en heure d'été.
  assert.equal(nextRunAt(rule, at('2026-03-28T08:00:00Z')), at('2026-03-29T06:00:00Z'));
});

test('nextRunAt : hebdomadaire (1 = lundi … 7 = dimanche)', () => {
  const monday = { frequency: 'weekly', day: 1, atTime: '09:00', timezone: 'Europe/Paris' };
  // 2026-12-10 est un jeudi
  assert.equal(paris(nextRunAt(monday, at('2026-12-10T12:00:00Z'))), '2026-12-14 09:00:00');
  assert.equal(paris(nextRunAt({ ...monday, day: 4 }, at('2026-12-10T12:00:00Z'))), '2026-12-17 09:00:00', 'jeudi à 9 h déjà passé : jeudi suivant');
  assert.equal(paris(nextRunAt({ ...monday, day: 7 }, at('2026-12-10T12:00:00Z'))), '2026-12-13 09:00:00');
});

test('nextRunAt : mensuel (le 1er par défaut) et annuel', () => {
  const monthly = { frequency: 'monthly', day: 1, atTime: '08:00', timezone: 'Europe/Paris' };
  assert.equal(paris(nextRunAt(monthly, at('2026-12-10T12:00:00Z'))), '2027-01-01 08:00:00', 'passage d\'année');
  assert.equal(paris(nextRunAt(monthly, at('2026-12-01T06:00:00Z'))), '2026-12-01 08:00:00', 'ce matin à 8 h');
  assert.equal(paris(nextRunAt(monthly, at('2026-12-01T07:00:00Z'))), '2027-01-01 08:00:00');
  assert.equal(paris(nextRunAt({ ...monthly, day: 28 }, at('2027-02-01T00:00:00Z'))), '2027-02-28 08:00:00');

  const yearly = { frequency: 'yearly', day: 15, month: 3, atTime: '10:00', timezone: 'Europe/Paris' };
  assert.equal(paris(nextRunAt(yearly, at('2026-12-10T12:00:00Z'))), '2027-03-15 10:00:00');
  assert.equal(paris(nextRunAt(yearly, at('2026-01-01T00:00:00Z'))), '2026-03-15 10:00:00');
});

test('nextRunAt : un autre fuseau', () => {
  const rule = { frequency: 'daily', atTime: '08:00', timezone: 'America/New_York' };
  assert.equal(nextRunAt(rule, at('2026-12-10T00:00:00Z')), at('2026-12-10T13:00:00Z'));
});

test('normalizeSettings : valeurs par défaut et refus des réglages incohérents', () => {
  assert.deepEqual(normalizeSettings({}).settings, { frequency: 'monthly', time: '08:00', timezone: 'Europe/Paris', day: 1, month: null });
  assert.deepEqual(normalizeSettings({ frequency: 'daily', day: 9 }).settings, { frequency: 'daily', time: '08:00', timezone: 'Europe/Paris', day: null, month: null });
  assert.equal(normalizeSettings({ frequency: 'weekly', day: 8 }).error, 'invalid_day');
  assert.equal(normalizeSettings({ frequency: 'monthly', day: 29 }).error, 'invalid_day');
  assert.equal(normalizeSettings({ frequency: 'monthly', day: 1.5 }).error, 'invalid_day');
  assert.equal(normalizeSettings({ frequency: 'yearly', day: 1, month: 13 }).error, 'invalid_month');
  assert.equal(normalizeSettings({ time: '8:00' }).error, 'invalid_time');
  assert.equal(normalizeSettings({ timezone: 'Nowhere/Land' }).error, 'invalid_timezone');
});

function setup(now, maxStorageBytes) {
  const ctx = makeStore({ now, maxStorageBytes });
  const schedules = createScheduleStore({ db: ctx.db, now });
  const queue = { poked: 0, poke() { this.poked++; } };
  const scheduler = createScheduler({ schedules, store: ctx.store, queue, log: silentLog, now });
  const add = (extra = {}) => schedules.create({
    clientId: ctx.clientId, name: 'Suivi', url: 'https://suivi.example/', host: 'suivi.example', owner: 'u1', recipients: ['a@b.fr'],
    settings: normalizeSettings({ frequency: 'daily' }).settings, ...extra,
  });
  return { ...ctx, schedules, scheduler, queue, add };
}

test('planificateur : lance le scan dû avec ses destinataires, puis programme le suivant', () => {
  let t = at('2026-12-10T05:00:00Z');
  const { schedules, scheduler, store, queue, add } = setup(() => t);
  const schedule = add();
  assert.equal(schedule.nextRunAt, at('2026-12-10T07:00:00Z'));

  scheduler.tick();
  assert.equal(store.list().total, 0, 'pas encore l\'heure');

  t = at('2026-12-10T07:00:05Z');
  scheduler.tick();
  const [scan] = store.list().items;
  assert.deepEqual([scan.kind, scan.scheduleId, scan.owner, scan.recipients, scan.host], ['schedule', schedule.id, 'u1', ['a@b.fr'], 'suivi.example']);
  assert.equal(queue.poked, 1);
  const after = schedules.getById(schedule.id);
  assert.equal(after.lastScanId, scan.id);
  assert.equal(after.nextRunAt, at('2026-12-11T07:00:00Z'));

  scheduler.tick();
  assert.equal(store.list().total, 1, 'une seule fois');
});

test('planning : commence à une date et finit à une autre', () => {
  let t = at('2026-12-10T05:00:00Z');
  const { schedules, scheduler, store, add } = setup(() => t);
  const schedule = add({ startsAt: at('2026-12-20T07:00:00Z'), endsAt: at('2026-12-22T07:00:00Z') });
  assert.equal(schedule.nextRunAt, at('2026-12-20T07:00:00Z'), 'la première occurrence à partir du début, pas demain');
  assert.deepEqual([schedule.startsAt, schedule.endsAt], [at('2026-12-20T07:00:00Z'), at('2026-12-22T07:00:00Z')]);

  t = at('2026-12-21T07:00:05Z');
  scheduler.tick();
  assert.equal(schedules.getById(schedule.id).nextRunAt, at('2026-12-22T07:00:00Z'), 'la dernière occurrence est celle de la fin');
  t = at('2026-12-22T07:00:05Z');
  scheduler.tick();
  assert.equal(schedules.getById(schedule.id).nextRunAt, null, 'plus rien après la fin');
  assert.equal(store.list().total, 1, 'le scan de la veille attendait encore : ce tour est sauté, sans repartir après la fin');

  const open = schedules.update(schedule.id, { ...schedules.getById(schedule.id), settings: normalizeSettings({ frequency: 'daily' }).settings, startsAt: null, endsAt: null });
  assert.notEqual(open.nextRunAt, null, 'sans limites le planning repart');
});

test('planificateur : un scan encore en attente du même planning n\'est pas doublé', () => {
  let t = at('2026-12-10T05:00:00Z');
  const { scheduler, store, schedules, add } = setup(() => t);
  const schedule = add();
  t = at('2026-12-10T07:00:05Z');
  scheduler.tick();
  t = at('2026-12-11T07:00:05Z'); // le premier scan n'a toujours pas tourné
  scheduler.tick();
  assert.equal(store.list().total, 1);
  assert.equal(schedules.getById(schedule.id).nextRunAt, at('2026-12-12T07:00:00Z'), 'passe à l\'occurrence suivante');
});

test('planificateur : un planning inactif ne tourne pas ; un retard (moteur arrêté) est rattrapé une seule fois', () => {
  let t = at('2026-12-10T05:00:00Z');
  const { scheduler, store, schedules, add } = setup(() => t);
  const inactive = add({ active: false });
  assert.equal(inactive.nextRunAt, null);
  const late = add({ name: 'Retard', host: 'retard.example', url: 'https://retard.example/' });
  t = at('2026-12-14T09:00:00Z'); // 3 jours plus tard
  scheduler.tick();
  assert.equal(store.list().total, 1);
  assert.equal(store.list().items[0].host, 'retard.example');
  assert.equal(schedules.getById(late.id).nextRunAt, at('2026-12-15T07:00:00Z'));
});

test('purge : les scans d\'un site sous planning actif sont protégés', async () => {
  let t = 1000;
  const ctx = setup(() => t++, 500);
  const { store, db } = ctx;
  const finish = async host => {
    const scan = addScan(ctx, host);
    store.claimNext(1);
    await store.complete(scan.id, sampleReport());
    db.prepare('UPDATE scans SET size_bytes = 400 WHERE id = ?').run(scan.id);
    return scan.id;
  };
  const followed = await finish('suivi.example'); // le plus ancien
  const other = await finish('autre.example');
  ctx.add();

  assert.equal(store.isFull(), true);
  assert.equal((await store.enforceQuota()).purged, 1);
  assert.ok(store.getById(followed), 'site suivi : conservé');
  assert.equal(store.getById(other), null);
});
