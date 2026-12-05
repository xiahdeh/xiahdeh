import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openDatabase } from '../src/db.js';
import { createClientStore } from '../src/clients.js';

const make = () => createClientStore({ db: openDatabase(':memory:') });

test('create : la clé n\'est rendue qu\'une fois et authentifie son client', () => {
  const clients = make();
  const { client, apiKey, webhookSecret } = clients.create({ name: 'site', role: 'admin', webhookUrl: 'https://app.example/hook' });
  assert.match(apiKey, /^xhd_[0-9a-f]{64}$/);
  assert.match(webhookSecret, /^[0-9a-f]{64}$/);
  assert.deepEqual(clients.authenticate(apiKey), client);
  assert.equal('keyHash' in client || 'webhookSecret' in client, false, 'aucun secret dans la vue du client');
  assert.deepEqual(clients.webhookTarget(client.id), { url: 'https://app.example/hook', secret: webhookSecret });
});

test('authenticate : clé inconnue, vide, trop longue ou non textuelle → null', () => {
  const clients = make();
  clients.create({ name: 'site-public', role: 'public' });
  for (const bad of ['xhd_' + '0'.repeat(64), '', 'x'.repeat(500), undefined, null, 42, {}]) {
    assert.equal(clients.authenticate(bad), null, String(bad));
  }
});

test('create : refuse noms, rôles, doublons et webhooks non sûrs', () => {
  const clients = make();
  clients.create({ name: 'site', role: 'admin' });
  assert.throws(() => clients.create({ name: 'site', role: 'admin' }), /existe déjà/);
  assert.throws(() => clients.create({ name: 'A', role: 'admin' }), /Nom invalide/);
  assert.throws(() => clients.create({ name: '../etc', role: 'admin' }), /Nom invalide/);
  assert.throws(() => clients.create({ name: 'autre', role: 'root' }), /Rôle invalide/);
  assert.throws(() => clients.create({ name: 'autre', role: 'client', webhookUrl: 'http://wp.example/hook' }), /https/);
  assert.throws(() => clients.create({ name: 'autre', role: 'client', webhookUrl: 'https://user:pass@wp.example/' }), /https/);
  assert.throws(() => clients.create({ name: 'autre', role: 'client', webhookUrl: 'pas une url' }), /invalide/);
});

test('rotateKey : l\'ancienne clé cesse de fonctionner', () => {
  const clients = make();
  const { apiKey: oldKey } = clients.create({ name: 'site', role: 'admin' });
  const { apiKey: newKey, client } = clients.rotateKey('site');
  assert.equal(clients.authenticate(oldKey), null);
  assert.equal(clients.authenticate(newKey).id, client.id);
});

test('revoke : la clé est refusée et le client ne peut plus être modifié', () => {
  const clients = make();
  const { apiKey } = clients.create({ name: 'tiers', role: 'client', webhookUrl: 'https://tiers.example/hook' });
  clients.revoke('tiers');
  assert.equal(clients.authenticate(apiKey), null);
  assert.throws(() => clients.rotateKey('tiers'), /introuvable ou révoqué/);
  assert.throws(() => clients.revoke('tiers'), /introuvable ou révoqué/);
  assert.equal(clients.webhookTarget(clients.list()[0].id), null);
  assert.ok(clients.list()[0].revokedAt);
});

test('setWebhook : nouveau secret à chaque changement, suppression sans URL', () => {
  const clients = make();
  const { client, webhookSecret } = clients.create({ name: 'site', role: 'admin', webhookUrl: 'https://a.example/hook' });
  const changed = clients.setWebhook('site', 'https://b.example/hook');
  assert.notEqual(changed.webhookSecret, webhookSecret);
  assert.equal(clients.webhookTarget(client.id).url, 'https://b.example/hook');
  assert.equal(clients.setWebhook('site', undefined).webhookSecret, null);
  assert.equal(clients.webhookTarget(client.id), null);
});
