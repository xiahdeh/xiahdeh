#!/usr/bin/env node
import { parseArgs } from 'node:util';
import { loadConfig } from '../src/config.js';
import { openDatabase } from '../src/db.js';
import { ROLES, createClientStore } from '../src/clients.js';

const USAGE = `Gestion des clients de l'API (clé d'accès + webhook).

  node bin/clients.js list
  node bin/clients.js create      --name <nom> --role <${ROLES.join('|')}> [--webhook-url <https://…>]
  node bin/clients.js rotate-key  --name <nom>
  node bin/clients.js set-webhook --name <nom> [--webhook-url <https://…>]   (sans URL : supprime le webhook)
  node bin/clients.js revoke      --name <nom>

La clé et le secret de webhook ne sont affichés qu'une seule fois.`;

const CONFIDENTIAL = '⚠ Confidentiel : à copier maintenant, jamais relisible ensuite.';

let args;
try {
  args = parseArgs({
    allowPositionals: true,
    options: { name: { type: 'string' }, role: { type: 'string' }, 'webhook-url': { type: 'string' } },
  });
} catch (err) {
  fail(err.message);
}
const [command] = args.positionals;
const { name, role, 'webhook-url': webhookUrl } = args.values;

function fail(message) {
  process.stderr.write(`${message}\n\n${USAGE}\n`);
  process.exit(1);
}

const secretLines = ({ apiKey, webhookSecret }) => [
  CONFIDENTIAL,
  apiKey && `  Clé API         : ${apiKey}`,
  webhookSecret && `  Secret webhook  : ${webhookSecret}`,
].filter(Boolean).join('\n');

const db = openDatabase(loadConfig().dbFile);
const clients = createClientStore({ db });
try {
  switch (command) {
    case 'list':
      console.table(clients.list().map(c => ({
        nom: c.name, rôle: c.role, webhook: c.webhookUrl ?? '—', créé: new Date(c.createdAt).toISOString(), révoqué: c.revokedAt ? new Date(c.revokedAt).toISOString() : '—',
      })));
      break;
    case 'create': {
      if (!name || !role) fail('--name et --role sont obligatoires');
      const created = clients.create({ name, role, webhookUrl });
      console.log(`Client « ${created.client.name} » (${created.client.role}) créé.\n${secretLines(created)}`);
      break;
    }
    case 'rotate-key': {
      if (!name) fail('--name est obligatoire');
      const rotated = clients.rotateKey(name);
      console.log(`Nouvelle clé pour « ${name} » ; l'ancienne est invalide.\n${secretLines(rotated)}`);
      break;
    }
    case 'set-webhook': {
      if (!name) fail('--name est obligatoire');
      const updated = clients.setWebhook(name, webhookUrl);
      console.log(updated.webhookSecret
        ? `Webhook de « ${name} » mis à jour ; l'ancien secret est invalide.\n${secretLines(updated)}`
        : `Webhook de « ${name} » supprimé.`);
      break;
    }
    case 'revoke':
      if (!name) fail('--name est obligatoire');
      clients.revoke(name);
      console.log(`Client « ${name} » révoqué : sa clé ne fonctionne plus.`);
      break;
    default:
      fail(command ? `Commande inconnue : ${command}` : 'Commande manquante');
  }
} catch (err) {
  process.stderr.write(`Erreur : ${err.message}\n`);
  process.exitCode = 1;
} finally {
  db.close();
}
