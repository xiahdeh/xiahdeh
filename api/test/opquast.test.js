import { test } from 'node:test';
import assert from 'node:assert/strict';
import { analyzeHtml, evaluateOpquast } from '../src/tools/opquast.js';
import { ALL_RULES } from '../src/tools/opquastRules.js';

const byId = rules => Object.fromEntries(rules.map(r => [r.id, r]));

test('le catalogue Opquast : 245 règles uniques, toutes « skipped » sans donnée', () => {
  assert.equal(ALL_RULES.length, 245);
  assert.equal(new Set(ALL_RULES.map(r => r.id)).size, 245);
  const rules = evaluateOpquast({});
  assert.equal(rules.length, 245);
  assert.ok(rules.every(r => r.status === 'skipped' && r.ai === false));
});

test('analyzeHtml : une bonne page', () => {
  const html = `<!doctype html><html lang="fr"><head><link rel="icon" href="/f.ico"><link rel="stylesheet" media="print" href="p.css">
    <meta name="viewport" content="width=device-width, initial-scale=1"></head><body><a href="#contenu">Aller au contenu</a>
    <h1>Titre</h1><h2>Sous-titre</h2><a href="/a" id="a">Lien</a><form><label for="mail">E-mail</label><input id="mail" type="email" name="email"></form></body></html>`;
  const { verdicts: v } = analyzeHtml(html);
  assert.deepEqual(
    [v.htmlLang, v.hasFavicon, v.printStyles, v.zoomNotBlocked, v.hasSkipLinks, v.singleH1, v.noHeadingSkips, v.noEmptyLinks, v.noDuplicateIds, v.inputsLabeled, v.appropriateTypes],
    Array(11).fill(true),
  );
  assert.equal(v.videoAutoplay, null, 'pas de vidéo : rien à juger');
});

test('analyzeHtml : une mauvaise page, avec des extraits des éléments en cause', () => {
  const html = `<html><head><meta name="viewport" content="width=device-width, user-scalable=no"></head><body>
    <h1>A</h1><h1>B</h1><h4>Saut</h4><a href="/x" id="x"></a><a href="/y" id="x" target="_blank">Y</a>
    <video autoplay src="v.mp4"></video>
    <form><input type="text" name="email"><input type="text" id="nom"></form></body></html>`;
  const { verdicts: v, nodes: n, h1Count } = analyzeHtml(html);
  assert.equal(v.htmlLang, false);
  assert.equal(v.zoomNotBlocked, false);
  assert.equal(v.singleH1, false);
  assert.equal(h1Count, 2);
  assert.equal(v.noHeadingSkips, false);
  assert.deepEqual(n.headingSkips, ['H1 → H4']);
  assert.equal(v.noEmptyLinks, false);
  assert.equal(v.noDuplicateIds, false);
  assert.deepEqual(n.duplicateIds, ['id="x"']);
  assert.equal(v.newWindowWarning, false);
  assert.equal(v.videoAutoplay, false);
  assert.equal(v.inputsLabeled, false);
  assert.equal(v.appropriateTypes, false);
});

test('evaluateOpquast : verdicts du serveur et de la page, extraits seulement pour les échecs', () => {
  const rules = byId(evaluateOpquast({ page: {
    html: '<html><body><a href="/x"></a></body></html>',
    probes: { robotsTxt: true, sitemap: false, compression: true, charset: null },
  } }));
  assert.equal(rules[219].status, 'passed');
  assert.equal(rules[220].status, 'failed');
  assert.equal(rules[228].status, 'skipped', 'sonde inconnue (null) : la règle n\'est pas jugée');
  assert.equal(rules[136].status, 'failed');
  assert.deepEqual(rules[136].details, ['<a href="/x"></a>']);
  assert.equal(rules[130].status, 'failed', 'pas de lang sur <html>');
  assert.equal(rules[130].details, undefined);
});

test('evaluateOpquast : les verdicts programmatiques l\'emportent sur ceux de l\'IA ; le reste vient de l\'IA', () => {
  const rules = byId(evaluateOpquast({
    page: { html: '<html lang="fr"><body></body></html>', probes: {} },
    ai: [{ id: 130, status: 'failed' }, { id: 1, status: 'passed' }, { id: 99999, status: 'passed' }],
  }));
  assert.equal(rules[130].status, 'passed', 'la sonde programmatique décide');
  assert.equal(rules[130].ai, false);
  assert.deepEqual([rules[1].status, rules[1].ai], ['passed', true]);
  assert.equal(rules[99999], undefined, 'règle inconnue ignorée');
});
