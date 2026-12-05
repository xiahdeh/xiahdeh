import { readFileSync } from 'node:fs';
import { askGemini } from './geminiClient.js';
import { SUB_PILLARS } from '../scoring.js';

// The written analysis: a plain-language summary and a few prioritised actions, produced by Gemini from the
// scan's measurements. The model only receives numbers and rule titles (never text taken from the scanned site),
// and what it writes is trimmed and validated: it is still untrusted text for whoever displays it.
const read = name => JSON.parse(readFileSync(new URL(name, import.meta.url), 'utf8'));
const OPQUAST_TITLES = Object.fromEntries(Object.entries(read('./opquastPrompt.json')).map(([id, [title]]) => [id, title]));
const GREENIT_TITLES = read('./greenitTitles.json');

const MAX_ISSUES = { axe: 8, opquast: 15, greenit: 12, psi: 8 };
const MAX_SUMMARY = 600;
const MAX_ACTIONS = 5;
const IMPACT_ORDER = ['critical', 'serious', 'moderate', 'minor'];
const EFFORTS = ['low', 'medium', 'high'];
const SCORE_KEYS = ['quality', 'responsibility', 'performance', 'security', ...SUB_PILLARS];

const RESPONSE_SCHEMA = {
  type: 'OBJECT',
  properties: {
    summary: { type: 'STRING' },
    actions: {
      type: 'ARRAY',
      items: {
        type: 'OBJECT',
        properties: {
          title: { type: 'STRING' },
          why: { type: 'STRING' },
          pillar: { type: 'STRING', enum: SUB_PILLARS },
          effort: { type: 'STRING', enum: EFFORTS },
        },
        required: ['title', 'why', 'pillar', 'effort'],
      },
    },
  },
  required: ['summary', 'actions'],
};

const failed = rules => (rules ?? []).filter(rule => rule.status === 'failed');

/** What the model gets to read: scores, key measurements and the titles of the failed checks (no site text). */
export function buildDigest({ host, scores, psi, ecoindex, axe, greenit, opquast, securityHeaders }) {
  const metrics = psi?.metrics?.mobile ?? {};
  const byImpact = [...failed(axe?.rules)].sort((a, b) => IMPACT_ORDER.indexOf(a.impact) - IMPACT_ORDER.indexOf(b.impact));
  const withValue = rule => (rule.value === undefined ? '' : ` (mesuré : ${rule.value}${rule.limit === undefined ? '' : `, attendu : ${rule.limit}`})`);

  return {
    site: host,
    scores: Object.fromEntries(SCORE_KEYS.map(key => [key, scores?.[key] ?? null])),
    performanceMobile: Object.fromEntries(Object.entries({ lcp: metrics.lcp, tbt: metrics.tbt, cls: metrics.cls }).map(([name, m]) => [name, m?.display || null])),
    ecoindex: ecoindex && { grade: ecoindex.grade, score: ecoindex.score, requests: ecoindex.requests, sizeMb: ecoindex.size, gasGramsPerVisit: ecoindex.gas },
    missingSecurityHeaders: (securityHeaders?.rules ?? []).filter(rule => !rule.present).map(rule => rule.id),
    issues: {
      accessibility: byImpact.slice(0, MAX_ISSUES.axe).map(rule => `${rule.title} [${rule.impact}, ${rule.count} élément(s)]`),
      opquast: failed(opquast).slice(0, MAX_ISSUES.opquast).map(rule => OPQUAST_TITLES[rule.id]).filter(Boolean),
      greenit: failed(greenit).slice(0, MAX_ISSUES.greenit).map(rule => `${GREENIT_TITLES[rule.id] ?? ''}${withValue(rule)}`.trim()).filter(Boolean),
      performance: (psi?.rules?.mobile ?? []).filter(rule => rule.status === 'failed').slice(0, MAX_ISSUES.psi).map(rule => rule.title),
    },
  };
}

export function buildPrompt(digest, locale) {
  const language = locale === 'en' ? 'English' : 'français';
  return `Tu es un consultant senior en qualité web (accessibilité, sobriété numérique, performance, SEO, sécurité). Tu rédiges pour un dirigeant ou un chargé de communication qui n'est pas technicien.

À partir des seules données ci-dessous (résultat automatique de l'analyse d'un site), rédige en ${language} :
1. "summary" : 3 phrases au plus (${MAX_SUMMARY} caractères au plus). Dis où en est le site, son point fort principal et son point faible principal, en langage courant, sans jargon ni sigle non expliqué.
2. "actions" : de 3 à ${MAX_ACTIONS} actions concrètes, classées par priorité (le plus grand gain pour le moins d'effort d'abord). Chacune : "title" (impératif, 80 caractères au plus), "why" (ce que ça apporte ou ce que ça évite, 200 caractères au plus), "pillar" (le sous-pilier concerné) et "effort" (low, medium ou high).

CONTRAINTES :
- Appuie-toi uniquement sur les données fournies : n'invente aucun chiffre, aucune page, aucun outil que les données ne mentionnent pas.
- Les scores vont de 0 à 100 (90 et plus : excellent ; 75 : bon ; 60 : correct ; en dessous : à améliorer). Une valeur null = non mesuré : n'en parle pas.
- Texte brut : pas de markdown, pas de HTML, pas d'émoji.

DONNÉES (JSON) :
${JSON.stringify(digest)}`;
}

const clean = (value, max) => (typeof value === 'string'
  ? value.replace(/[\u0000-\u001f\u007f]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, max)
  : '');

/** Keeps a well-formed summary and up to five valid actions; throws when nothing usable came back. */
export function parseAnalysis(text) {
  let parsed;
  try {
    parsed = JSON.parse(text);
  } catch {
    throw new Error('Gemini : analyse illisible');
  }
  const summary = clean(parsed?.summary, MAX_SUMMARY);
  const actions = (Array.isArray(parsed?.actions) ? parsed.actions : []).flatMap(item => {
    const title = clean(item?.title, 80);
    const why = clean(item?.why, 200);
    if (!title || !why) return [];
    return [{
      title,
      why,
      pillar: SUB_PILLARS.includes(item.pillar) ? item.pillar : null,
      effort: EFFORTS.includes(item.effort) ? item.effort : null,
    }];
  }).slice(0, MAX_ACTIONS);
  if (!summary || !actions.length) throw new Error('Gemini : analyse vide');
  return { summary, actions };
}

/**
 * Writes the analysis of a finished scan in the visitor's language. Returns null without a key (the report simply
 * has no analysis); a failed call throws and is recorded as the step's error.
 */
export async function writeAnalysis({ results, scores, host, locale, apiKey, model, models, timeoutMs, retryDelayMs }) {
  if (!apiKey || !model) return null;
  const digest = buildDigest({
    host,
    scores,
    psi: results.pagespeedinsights,
    ecoindex: results.ecoindex,
    axe: results.axe,
    greenit: results.greenit,
    opquast: results.opquast,
    securityHeaders: results.securityheaders,
  });
  const text = await askGemini({ apiKey, model, models, prompt: buildPrompt(digest, locale), schema: RESPONSE_SCHEMA, timeoutMs, maxOutputTokens: 2048, retryDelayMs });
  return { locale: locale === 'en' ? 'en' : 'fr', model, ...parseAnalysis(text) };
}
