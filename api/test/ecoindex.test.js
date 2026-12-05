import { test } from 'node:test';
import assert from 'node:assert/strict';
import { computeEcoindex } from '../src/tools/ecoindex.js';

test('computeEcoindex : page vide = A, page énorme = G', () => {
  assert.deepEqual(computeEcoindex(0, 0, 0), { score: 100, grade: 'A', dom: 0, requests: 0, size: 0, water: 1.5, gas: 1 });
  const huge = computeEcoindex(600_000, 4000, 300_000);
  assert.deepEqual([huge.score, huge.grade, huge.water, huge.gas], [0, 'G', 4.5, 3]);
});

test('computeEcoindex : quantile exact, taille en Mo, eau et gaz', () => {
  // 159 éléments, 25 requêtes et 319,53 Ko sont tous au quantile 3 : 100 − 5 × (3×3 + 2×3 + 3) / 6 = 85
  const page = computeEcoindex(159, 25, 319.53);
  assert.equal(page.score, 85);
  assert.equal(page.grade, 'A');
  assert.equal(page.size, 0.32);
  assert.equal(page.water, 1.95); // 3 + 3 × (50 − 85) / 100
  assert.equal(page.gas, 1.3);    // 2 + 2 × (50 − 85) / 100
});

test('computeEcoindex : la note A–G change quand le score dépasse strictement le seuil', () => {
  // seules les requêtes varient : 95 requêtes = quantile 12 → score 80 (pas > 80 : B) ; 78 = quantile 10 → score 83 (A)
  assert.deepEqual(computeEcoindex(0, 95, 0), { ...computeEcoindex(0, 95, 0), score: 80, grade: 'B' });
  assert.equal(computeEcoindex(0, 78, 0).grade, 'A');
});
