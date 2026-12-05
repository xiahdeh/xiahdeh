import { createHash, randomBytes } from 'node:crypto';

/** public = visitor-facing calls only · client = its own scans · admin = everything. */
export const ROLES = Object.freeze(['public', 'client', 'admin']);

const NAME_PATTERN = /^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/;
const MAX_KEY_LENGTH = 200;

const newId = () => randomBytes(16).toString('hex');
const newSecret = () => randomBytes(32).toString('hex');
// The `xhd_` prefix lets secret scanners recognise a leaked key.
const newApiKey = () => `xhd_${randomBytes(32).toString('hex')}`;
const hashKey = key => createHash('sha256').update(key).digest('hex');

/** Row → what may be shown to humans or logged: never the key hash nor the webhook secret. */
const toClient = row => (row && {
  id: row.id,
  name: row.name,
  role: row.role,
  webhookUrl: row.webhook_url,
  createdAt: row.created_at,
  revokedAt: row.revoked_at,
});

function checkWebhookUrl(raw) {
  let url;
  try { url = new URL(raw); } catch { throw new Error('URL de webhook invalide'); }
  if (url.protocol !== 'https:' || url.username || url.password) {
    throw new Error('Le webhook doit être une URL https sans identifiants');
  }
  return url.href;
}

/**
 * API clients. A key is 256 random bits, so an unsalted SHA-256 digest is enough
 * to store it, and the digest lookup does not leak anything useful through timing:
 * an attacker cannot steer a hash prefix without already knowing the key.
 */
export function createClientStore({ db, now = Date.now }) {
  const q = {
    insert: db.prepare('INSERT INTO clients (id, name, role, key_hash, webhook_url, webhook_secret, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'),
    byName: db.prepare('SELECT * FROM clients WHERE name = ?'),
    activeByName: db.prepare('SELECT * FROM clients WHERE name = ? AND revoked_at IS NULL'),
    byHash: db.prepare('SELECT * FROM clients WHERE key_hash = ? AND revoked_at IS NULL'),
    byId: db.prepare('SELECT * FROM clients WHERE id = ?'),
    all: db.prepare('SELECT * FROM clients ORDER BY created_at'),
    setKey: db.prepare('UPDATE clients SET key_hash = ? WHERE id = ?'),
    setWebhook: db.prepare('UPDATE clients SET webhook_url = ?, webhook_secret = ? WHERE id = ?'),
    revoke: db.prepare('UPDATE clients SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL'),
  };

  const active = name => {
    const row = q.activeByName.get(String(name));
    if (!row) throw new Error(`Client « ${name} » introuvable ou révoqué`);
    return row;
  };

  return {
    /** The secrets are returned once, here; they cannot be read back afterwards. */
    create({ name, role, webhookUrl = null }) {
      if (!NAME_PATTERN.test(String(name))) throw new Error('Nom invalide : 3 à 40 caractères, minuscules, chiffres et tirets');
      if (!ROLES.includes(role)) throw new Error(`Rôle invalide (${ROLES.join(', ')})`);
      if (q.byName.get(name)) throw new Error(`Un client « ${name} » existe déjà`);
      const url = webhookUrl ? checkWebhookUrl(webhookUrl) : null;
      const id = newId();
      const apiKey = newApiKey();
      const webhookSecret = url ? newSecret() : null;
      q.insert.run(id, name, role, hashKey(apiKey), url, webhookSecret, now());
      return { client: toClient(q.byId.get(id)), apiKey, webhookSecret };
    },

    /** Resolves an `X-API-Key` value to its client, or null (unknown, malformed or revoked). */
    authenticate(apiKey) {
      if (typeof apiKey !== 'string' || !apiKey || apiKey.length > MAX_KEY_LENGTH) return null;
      return toClient(q.byHash.get(hashKey(apiKey))) ?? null;
    },

    /** Where and how to sign webhooks for this client; null when it has none or is revoked. */
    webhookTarget(clientId) {
      const row = q.byId.get(clientId);
      return row && !row.revoked_at && row.webhook_url ? { url: row.webhook_url, secret: row.webhook_secret } : null;
    },

    list: () => q.all.all().map(toClient),

    rotateKey(name) {
      const row = active(name);
      const apiKey = newApiKey();
      q.setKey.run(hashKey(apiKey), row.id);
      return { client: toClient(q.byId.get(row.id)), apiKey };
    },

    /** New URL → new secret. No URL removes the webhook. */
    setWebhook(name, webhookUrl) {
      const row = active(name);
      const url = webhookUrl ? checkWebhookUrl(webhookUrl) : null;
      const webhookSecret = url ? newSecret() : null;
      q.setWebhook.run(url, webhookSecret, row.id);
      return { client: toClient(q.byId.get(row.id)), webhookSecret };
    },

    revoke(name) {
      const row = active(name);
      q.revoke.run(now(), row.id);
      return toClient(q.byId.get(row.id));
    },
  };
}
