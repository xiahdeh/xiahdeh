import { checkSecurityHeaders } from './tools/securityHeaders.js';
import { runPsi } from './tools/psi.js';
import { runBrowser } from './tools/browser.js';
import { computeEcoindex } from './tools/ecoindex.js';
import { collectPage } from './tools/page.js';
import { evaluateGreenit } from './tools/greenit.js';
import { evaluateOpquast } from './tools/opquast.js';
import { analyzeOpquast } from './tools/gemini.js';
import { writeAnalysis } from './tools/analysis.js';
import { computeScores, psiSubPillarScores, ruleSubPillars, SUB_PILLARS } from './scoring.js';

export const REPORT_SCHEMA = 2;

// Each step is one unit of progress shown to the visitor. `required` steps abort the scan (and trigger a retry)
// on failure; optional ones are recorded in the report (`errors`) and the scan still completes. A step with
// `needs` starts once those steps are settled and receives their results (`results`: only the ones that succeeded).
const STEPS = [
  { id: 'security_headers', required: true,  run: ctx => checkSecurityHeaders(ctx.url, ctx) },
  { id: 'psi_mobile',       required: true,  run: ctx => runPsi(ctx.url, 'mobile', ctx) },
  { id: 'psi_desktop',      required: true,  run: ctx => runPsi(ctx.url, 'desktop', ctx) },
  { id: 'browser',          required: false, run: ctx => runBrowser(ctx.url, ctx) },   // EcoIndex + axe-core + the page's requests
  { id: 'page',             required: false, run: ctx => collectPage(ctx.url, ctx) },  // HTML, server probes, W3C, green hosting
  {
    id: 'greenit', required: false, needs: ['page', 'browser', 'security_headers', 'psi_mobile', 'psi_desktop'],
    run: (ctx, r) => evaluateGreenit({ page: r.page, browser: r.browser, securityHeaders: r.security_headers, psi: [r.psi_mobile, r.psi_desktop] }),
  },
  {
    // The AI judges only the Opquast rules the HTML and the server probes could not decide.
    id: 'gemini', required: false, needs: ['page', 'security_headers'],
    run: (ctx, r) => analyzeOpquast({
      url: ctx.url, page: r.page, securityHeaders: r.security_headers, apiKey: ctx.geminiApiKey, model: ctx.geminiModel, models: ctx.geminiModels, timeoutMs: ctx.timeoutMs,
      ruleIds: evaluateOpquast({ page: r.page }).filter(rule => rule.status === 'skipped').map(rule => rule.id),
    }),
  },
  { id: 'opquast', required: false, needs: ['page', 'gemini'], run: (ctx, r) => evaluateOpquast({ page: r.page, ai: r.gemini }) },
];

export const STEP_IDS = [...STEPS.map(s => s.id), 'analysis']; // 'analysis' runs once every other step is settled

const average = values => {
  const valid = values.filter(v => v != null);
  return valid.length ? Math.round(valid.reduce((a, b) => a + b, 0) / valid.length) : null;
};

/** Merges the mobile and desktop PSI runs: averaged scores at the root, per-device detail below. */
function buildPsi(mobile, desktop, deviceSubPillars) {
  const avg = key => average([mobile.scores[key], desktop.scores[key]]);
  const withSubPillars = (parsed, device) => ({ ...parsed.scores, ...deviceSubPillars[device] });
  const mobileScores = withSubPillars(mobile, 'mobile');
  const desktopScores = withSubPillars(desktop, 'desktop');
  const averaged = Object.fromEntries(
    [...Object.keys(mobile.scores), ...SUB_PILLARS].map(key => [key, average([mobileScores[key], desktopScores[key]])]),
  );
  return {
    scores: { ...averaged, mobile: mobileScores, desktop: desktopScores },
    metrics: { mobile: mobile.metrics, desktop: desktop.metrics },
    rules: { mobile: mobile.audits, desktop: desktop.audits },
  };
}

const decided = rules => rules.filter(r => r.status === 'passed' || r.status === 'failed');
const withSubPillars = (tool, rules) => rules.map(rule => ({ ...rule, 'sub-pillars': ruleSubPillars(tool, rule.id) }));

/** Runs every step (in parallel, each as soon as its `needs` are settled) and assembles the versioned report. `onStep(stepId, 'running' | 'done' | 'error')`. Throws when a required step fails. */
export async function runPipeline(scan, { config, onStep = () => {}, signal, geminiModels }) {
  const startedAt = Date.now();
  const canceled = () => new Error('Analyse annulée');
  const ctx = {
    signal,
    url: scan.url,
    locale: scan.locale,
    apiKey: config.psiApiKey,
    appOrigin: config.appOrigin,
    browserPath: config.browserPath,
    geminiApiKey: config.geminiApiKey,
    geminiModel: config.geminiModel,
    geminiModels,
    timeoutMs: config.toolTimeoutMs,
  };

  const settled = new Map(); // step id → Promise<{ step, value } | { step, error }>
  const results = {};
  for (const step of STEPS) {
    settled.set(step.id, (async () => {
      await Promise.all((step.needs ?? []).map(id => settled.get(id)));
      if (signal?.aborted) return { step, error: canceled().message };
      onStep(step.id, 'running');
      try {
        const value = await step.run(ctx, results);
        results[step.id] = value;
        onStep(step.id, 'done');
        return { step, value };
      } catch (err) {
        onStep(step.id, 'error');
        return { step, error: err.message || String(err) };
      }
    })());
  }
  // A canceled scan stops waiting at once (the tools still running finish on their own and their results are dropped).
  const aborted = new Promise((_, reject) => signal?.addEventListener('abort', () => reject(canceled()), { once: true }));
  aborted.catch(() => {}); // rejects only if the scan is canceled after the race was settled
  const outcomes = await Promise.race([Promise.all(settled.values()), aborted]);
  if (signal?.aborted) throw canceled();

  const failedRequired = outcomes.filter(o => o.error && o.step.required);
  if (failedRequired.length) {
    throw new Error(failedRequired.map(o => `${o.step.id}: ${o.error}`).join(' | '));
  }

  const deviceSubPillars = {
    mobile: psiSubPillarScores(results.psi_mobile.audits),
    desktop: psiSubPillarScores(results.psi_desktop.audits),
  };

  const securityheaders = results.security_headers;
  const pagespeedinsights = buildPsi(results.psi_mobile, results.psi_desktop, deviceSubPillars);
  const { browser, greenit, opquast } = results;
  const ecoindex = browser && { ...computeEcoindex(browser.dom, browser.requests, browser.sizeKb), oversizedImages: browser.oversizedImages };
  const axe = browser?.axe;
  const scores = computeScores({ psi: deviceSubPillars, securityHeaders: securityheaders, axe, ecoindex, greenit, opquast });
  const errors = Object.fromEntries(outcomes.filter(o => o.error).map(o => [o.step.id, o.error]));

  // The written analysis comes last: it reads the finished scores and rules. Optional like the other extras.
  let analysis = null;
  onStep('analysis', 'running');
  try {
    analysis = await writeAnalysis({
      results: { pagespeedinsights, securityheaders, ecoindex, axe, greenit, opquast },
      scores,
      host: scan.host,
      locale: scan.locale,
      apiKey: config.geminiApiKey,
      model: config.geminiModel,
      models: geminiModels,
      timeoutMs: config.toolTimeoutMs,
    });
    onStep('analysis', 'done');
  } catch (err) {
    onStep('analysis', 'error');
    errors.analysis = err.message || String(err);
  }

  return {
    schema: REPORT_SCHEMA,
    id: scan.id,
    url: scan.url,
    host: scan.host,
    locale: scan.locale,
    createdAt: scan.createdAt,
    finishedAt: Date.now(),
    durationMs: Date.now() - startedAt,
    engineVersion: config.version,
    scores,
    ...(analysis && { analysis }),
    tools: {
      pagespeedinsights,
      securityheaders,
      ...(ecoindex && { ecoindex }),
      ...(axe && { axe }),
      ...(greenit && { greenit: { rules: withSubPillars('greenit', greenit), evaluated: decided(greenit).length } }),
      ...(opquast && { opquast: { rules: withSubPillars('opquast', opquast), evaluated: decided(opquast).length } }),
    },
    ...(Object.keys(errors).length && { errors }),
  };
}
