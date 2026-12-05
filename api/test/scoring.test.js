import { test } from 'node:test';
import assert from 'node:assert/strict';
import { computeScores, getAuditSubPillars, gradeOf, psiSubPillarScores } from '../src/scoring.js';

test('getAuditSubPillars : règle → groupe → catégorie', () => {
  assert.deepEqual(getAuditSubPillars('unused-javascript', null, 'performance'), ['sobriety']);
  assert.deepEqual(getAuditSubPillars('x', 'best-practices-trust-safety', 'best-practices'), ['stability', 'conformity']);
  assert.deepEqual(getAuditSubPillars('x', null, 'seo'), ['visibility']);
  assert.deepEqual(getAuditSubPillars('x', null, 'inconnue'), []);
});

test('psiSubPillarScores : part d\'audits réussis par sous-pilier', () => {
  const scores = psiSubPillarScores([
    { status: 'passed', 'sub-pillars': ['efficiency'] },
    { status: 'failed', 'sub-pillars': ['efficiency', 'sobriety'] },
    { status: 'average', 'sub-pillars': ['sobriety'] },
    { status: 'passed', 'sub-pillars': [] },
  ]);
  assert.deepEqual(scores, { sobriety: 0, efficiency: 50 });
});

test('computeScores : PSI compte pour une voix, les en-têtes renforcent la stabilité', () => {
  const scores = computeScores({
    psi: {
      mobile:  { accessibility: 80, sobriety: 60, efficiency: 70, visibility: 90, stability: 100, conformity: 50 },
      desktop: { accessibility: 100, sobriety: 80, efficiency: 90, visibility: 90, stability: 100, conformity: 50 },
    },
    securityHeaders: { rules: [{ status: 'passed' }, { status: 'failed' }] }, // 50 %
  });
  assert.equal(scores.accessibility, 90);
  assert.equal(scores.sobriety, 70);
  assert.equal(scores.stability, 75); // moyenne(100 PSI, 50 en-têtes)
  assert.equal(scores.conformity, 50);
  assert.equal(scores.responsibility, 80); // moyenne(90, 70)
  assert.equal(scores.performance, 85);    // moyenne(80, 90)
  assert.equal(scores.security, 63);       // moyenne(75, 50) arrondie
  assert.equal(scores.quality, 76);        // moyenne(80, 85, 63)
});

test('computeScores : Axe vote pour l\'accessibilité, EcoIndex pour la sobriété', () => {
  const scores = computeScores({
    psi: {
      mobile:  { accessibility: 80, sobriety: 60 },
      desktop: { accessibility: 100, sobriety: 80 },
    },
    axe: { rules: [{ status: 'passed' }, { status: 'passed' }, { status: 'passed' }, { status: 'failed' }] }, // 75 %
    ecoindex: { score: 50 },
  });
  assert.equal(scores.accessibility, 83); // moyenne(90 PSI, 75 Axe) arrondie
  assert.equal(scores.sobriety, 60);      // moyenne(70 PSI, 50 EcoIndex)
});

test('computeScores : sans PSI, Axe et EcoIndex suffisent ; une règle Axe non tranchée est ignorée', () => {
  const scores = computeScores({ axe: { rules: [{ status: 'passed' }, { status: 'unknown' }] }, ecoindex: { score: 0 } });
  assert.equal(scores.accessibility, 100);
  assert.equal(scores.sobriety, 0, 'un EcoIndex de 0 est une vraie note, pas une absence');
  assert.equal(scores.efficiency, null);
});

test('computeScores : GreenIT vote dans les sous-piliers de ses règles, les règles non jugées ne comptent pas', () => {
  const scores = computeScores({ greenit: [
    { id: 21, status: 'passed' },  // sobriety + efficiency
    { id: 32, status: 'failed' },  // sobriety + efficiency
    { id: 61, status: 'passed' },  // conformity
    { id: 1, status: 'failed' },   // règle non mesurable (skip) mais présente : elle compte si on la juge
    { id: 35, status: 'skipped' }, // non jugée
  ] });
  assert.equal(scores.efficiency, 50);   // 21 réussie, 32 échouée
  assert.equal(scores.sobriety, 33);     // 21 réussie, 32 et 1 échouées
  assert.equal(scores.conformity, 100);
  assert.equal(scores.visibility, null);
});

test('computeScores : Opquast ne vote qu\'à partir de 100 règles jugées (sinon l\'IA n\'a pas tourné)', () => {
  const programmatic = Array.from({ length: 27 }, (_, i) => ({ id: i + 1, status: 'failed' }));
  assert.equal(computeScores({ opquast: programmatic }).quality, null, '27 règles : pas de vote');
  const withAi = Array.from({ length: 120 }, (_, i) => ({ id: i + 1, status: i % 2 ? 'passed' : 'failed' }));
  assert.notEqual(computeScores({ opquast: withAi }).quality, null);
});

test('computeScores sans donnée : tout est null', () => {
  const scores = computeScores({});
  assert.equal(scores.quality, null);
  assert.equal(Object.keys(scores).length, 10);
});

test('gradeOf : seuils A–F', () => {
  assert.deepEqual([95, 80, 65, 50, 35, 10, null].map(gradeOf), ['A', 'B', 'C', 'D', 'E', 'F', null]);
});
