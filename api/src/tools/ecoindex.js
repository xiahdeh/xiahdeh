// EcoIndex reference implementation — https://github.com/cnumr/EcoindexApp

const QUANTILES_DOM = [
  0, 47, 75, 159, 233, 298, 358, 417, 476, 537,
  603, 674, 753, 843, 949, 1076, 1237, 1459, 1801, 2479, 594601,
];

const QUANTILES_REQUESTS = [
  0, 2, 15, 25, 34, 42, 49, 56, 63, 70,
  78, 86, 95, 105, 117, 130, 147, 170, 205, 281, 3920,
];

const QUANTILES_SIZE_KB = [
  0, 1.37, 144.7, 319.53, 479.46, 631.97, 783.38, 937.91, 1098.62, 1265.47,
  1448.32, 1648.27, 1876.08, 2142.06, 2465.37, 2866.31, 3401.59, 4155.73, 5400.08, 8037.54, 223212.26,
];

// EcoIndex has its own A–G scale (not the A–F scale of the XIAHDEH scores).
const GRADES = [[80, 'A'], [70, 'B'], [55, 'C'], [40, 'D'], [25, 'E'], [10, 'F']];

/** Position of a value in a quantile table (linear interpolation), in [0, 20]. */
function quantilePosition(value, quantiles) {
  const last = quantiles.length - 1;
  if (value <= quantiles[0]) return 0;
  if (value >= quantiles[last]) return last;
  const i = quantiles.findIndex((q, index) => index < last && value < quantiles[index + 1]);
  return i + (value - quantiles[i]) / (quantiles[i + 1] - quantiles[i]);
}

const gradeOf = score => (GRADES.find(([min]) => score > min) ?? [0, 'G'])[1];
const round2 = value => Math.round(value * 100) / 100;

/** EcoIndex of one page view: score (0–100), grade (A–G), water (cl) and greenhouse gases (g CO2e). */
export function computeEcoindex(dom, requests, sizeKb) {
  const weighted = 3 * quantilePosition(dom, QUANTILES_DOM)
    + 2 * quantilePosition(requests, QUANTILES_REQUESTS)
    + quantilePosition(sizeKb, QUANTILES_SIZE_KB);
  const score = Math.max(0, Math.min(100, Math.round(100 - (5 * weighted) / 6)));

  return {
    score,
    grade: gradeOf(score),
    dom,
    requests,
    size: Math.round(sizeKb) / 1000, // MB
    water: round2(3 + (3 * (50 - score)) / 100),
    gas: round2(2 + (2 * (50 - score)) / 100),
  };
}
