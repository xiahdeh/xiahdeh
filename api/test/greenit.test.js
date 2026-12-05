import { test } from 'node:test';
import assert from 'node:assert/strict';
import { evaluateGreenit } from '../src/tools/greenit.js';
import { ALL_RULES } from '../src/tools/greenitRules.js';

const request = (url, extra = {}) => ({ url, host: new URL(url).hostname, type: 'other', status: 200, httpVersion: 'HTTP/2.0', mimeType: '', contentEncoding: 'gzip', cacheControl: 'max-age=3600', setCookie: false, ...extra });
const byId = rules => Object.fromEntries(rules.map(r => [r.id, r]));

test('le catalogue GreenIT : 119 règles, uniques, seules les règles « auto » peuvent être jugées', async () => {
  assert.equal(ALL_RULES.length, 119);
  assert.equal(new Set(ALL_RULES.map(r => r.id)).size, 119);
  const rules = await evaluateGreenit({
    page: { html: '<html lang="fr"><link media="print" href="p.css"><img src="a.png">', headers: {}, probes: { cache: true }, w3c: { errorCount: 0 }, greenHost: true, redirects: 0 },
    browser: { resources: [request('https://example.com/a.css', { mimeType: 'text/css' })], oversizedImages: 0 },
  });
  assert.equal(rules.length, 119);
  const auto = new Set(ALL_RULES.filter(r => r.measure === 'auto').map(r => r.id));
  for (const rule of rules) {
    if (!auto.has(rule.id)) assert.equal(rule.status, 'skipped', `la règle ${rule.id} n'est pas mesurable depuis une URL`);
  }
});

test('sans aucune donnée, tout reste « skipped » : une donnée manquante n\'est jamais un échec', async () => {
  const rules = await evaluateGreenit({});
  assert.ok(rules.every(r => r.status === 'skipped'));
});

test('requêtes de la visite : seuils, valeurs mesurées et verdicts', async () => {
  const requests = [
    request('https://example.com/', { mimeType: 'text/html' }),
    ...Array.from({ length: 11 }, (_, i) => request(`https://cdn.example.net/s${i}.css`, { mimeType: 'text/css', cacheControl: null })),
    request('https://other.example.org/f.woff2', { mimeType: 'font/woff2' }),
    request('https://other.example.org/g.woff2', { mimeType: 'font/woff2' }),
    request('https://other.example.org/h.woff2', { mimeType: 'font/woff2' }),
    request('https://old.example.com/a.js', { mimeType: 'application/javascript', httpVersion: 'http/1.1', contentEncoding: null }),
  ];
  const r = byId(await evaluateGreenit({ browser: { resources: requests } }));
  assert.deepEqual([r[35].status, r[35].value, r[35].limit], ['failed', 11, 10], '11 feuilles CSS');
  assert.deepEqual([r[32].status, r[32].value], ['failed', 3], '3 polices');
  assert.deepEqual([r[47].status, r[47].value], ['passed', 16]);
  assert.equal(r[83].status, 'failed', 'une requête en HTTP/1.1');
  assert.equal(r[83].value, 1);
  assert.equal(r[76].status, 'failed', 'un fichier JS non compressé');
  assert.deepEqual(r[76].details, ['https://old.example.com/a.js']);
  assert.equal(r[75].status, 'failed', 'ressources statiques sans Cache-Control');
  assert.equal(r[82].status, 'passed', '4 domaines, seuil 5');
});

test('HTML : lazy loading, inline volumineux, lisibilité, autoplay', async () => {
  const big = 'x'.repeat(1500);
  const html = `<html lang="fr"><style>${big}</style><script>${big}</script><script>${big}</script>`
    + '<img src="a.png"><img src="b.png" loading="lazy"><video autoplay src="v.mp4"></video><canvas></canvas>';
  const r = byId(await evaluateGreenit({ page: { html, headers: {}, probes: {} } }));
  assert.equal(r[42].status, 'failed', '3 blocs inline de plus de 1000 caractères');
  assert.equal(r[46].status, 'failed', 'la moitié des médias sans lazy loading, seuil 30 %');
  assert.equal(r[51].status, 'failed');
  assert.equal(r[106].status, 'failed', 'vidéo en lecture automatique');
  assert.equal(r[55].status, 'failed', 'élément canvas');
  assert.equal(r[110]?.status, 'skipped', 'trop peu de texte pour juger la lisibilité');
});

test('ce qui ne dépend pas de la page : HSTS, hébergement vert, W3C, redirections, TBT', async () => {
  const r = byId(await evaluateGreenit({
    page: { html: '', headers: {}, probes: {}, w3c: { errorCount: 2 }, greenHost: false, redirects: 3 },
    securityHeaders: { rules: [{ id: 'strict-transport-security', present: true, value: 'max-age=1; preload' }] },
    psi: [{ audits: [], metrics: { tbt: { value: 350 } } }],
  }));
  assert.equal(r[84].status, 'passed');
  assert.deepEqual(r[84].details, ['preload']);
  assert.equal(r[96].status, 'failed');
  assert.deepEqual([r[61].status, r[61].value], ['failed', 2]);
  assert.deepEqual([r[112].status, r[112].value], ['failed', 3]);
  assert.deepEqual([r[53].status, r[53].value], ['failed', 350]);
});
