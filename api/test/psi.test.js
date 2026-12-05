import { test } from 'node:test';
import assert from 'node:assert/strict';
import { parseLhr } from '../src/tools/psi.js';

const lhr = {
  categories: {
    performance: { score: 0.82, auditRefs: [{ id: 'unused-javascript' }, { id: 'redirects' }, { id: 'screenshot-thumbnails' }] },
    accessibility: { score: 0.95, auditRefs: [{ id: 'image-alt', group: 'a11y-names-labels' }] },
    seo: { score: 1, auditRefs: [{ id: 'is-crawlable' }, { id: 'manual-check' }] },
  },
  audits: {
    'unused-javascript': { score: 0.2, title: 'JS inutilisé', details: { type: 'opportunity', items: [{ url: 'https://x/a.js', wastedMs: 300 }] } },
    'redirects': { score: 0.6, title: 'Redirections', displayValue: '2 redirections' },
    'screenshot-thumbnails': { score: 1, title: 'ignoré' },
    'image-alt': { score: 1, title: 'Alt', details: { type: 'table', items: [{ node: { snippet: '<img>', nodeLabel: 'img' } }] } },
    'is-crawlable': { score: 1, title: 'Indexable' },
    'manual-check': { score: null, scoreDisplayMode: 'manual', title: 'manuel' },
    'first-contentful-paint': { numericValue: 1200, displayValue: '1,2 s', score: 0.9, title: 'FCP' },
  },
};

test('parseLhr : scores, métriques et audits triés échoués → moyens → réussis', () => {
  const parsed = parseLhr(lhr);
  assert.deepEqual(parsed.scores, { performance: 82, ally: 95, seo: 100 }, 'la catégorie accessibility devient « ally »');
  assert.equal(parsed.metrics.fcp.value, 1200);
  assert.equal(parsed.metrics.lcp, undefined, 'métrique absente du résultat');
  assert.deepEqual(parsed.audits.map(a => `${a.id}:${a.status}`), ['unused-javascript:failed', 'redirects:average', 'image-alt:passed', 'is-crawlable:passed']);
});

test('parseLhr : sous-piliers par règle, groupe puis catégorie ; détails simplifiés', () => {
  const byId = Object.fromEntries(parseLhr(lhr).audits.map(a => [a.id, a]));
  assert.deepEqual(byId['unused-javascript']['sub-pillars'], ['sobriety']);
  assert.deepEqual(byId['image-alt']['sub-pillars'], ['accessibility', 'visibility']);
  assert.deepEqual(byId['is-crawlable']['sub-pillars'], ['visibility']);
  assert.deepEqual(byId['unused-javascript'].details, { items: [{ label: '', url: 'https://x/a.js', wasted: 300 }] });
  assert.deepEqual(byId['image-alt'].details, { items: [{ html: '<img>', target: 'img' }] });
  assert.equal(byId.redirects.details, null);
});
