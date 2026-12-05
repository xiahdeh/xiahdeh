import { SCORE_KEYS } from './db.js';
import { ALL_RULES as GREENIT_RULES } from './tools/greenitRules.js';
import { ALL_RULES as OPQUAST_RULES } from './tools/opquastRules.js';

export const SUB_PILLARS = Object.freeze(['accessibility', 'sobriety', 'efficiency', 'visibility', 'stability', 'conformity']);

// Per-rule overrides — rules that differ from their group/category default.
const RULE_SUB_PILLARS = {
  // Performance rules that also concern sobriety
  'cache-insight':                   ['sobriety', 'efficiency'],
  'font-display-insight':            ['sobriety', 'efficiency'],
  'image-delivery-insight':          ['sobriety', 'efficiency'],
  'network-dependency-tree-insight': ['sobriety'],
  'render-blocking-insight':         ['sobriety'],
  'unused-javascript':               ['sobriety'],
  'unused-css-rules':                ['sobriety'],
  'unminified-css':                  ['sobriety'],
  'unminified-javascript':           ['sobriety'],
  'total-byte-weight':               ['sobriety'],
  'unsized-images':                  ['sobriety', 'efficiency'],
  'redirects':                       ['sobriety', 'efficiency'],
  'duplicated-javascript-insight':   ['sobriety', 'efficiency', 'stability'],
  'legacy-javascript-insight':       ['sobriety', 'efficiency', 'stability'],
  'third-parties-insight':           ['sobriety', 'efficiency'],
  // Visual stability also concerns accessibility
  'cumulative-layout-shift':         ['accessibility', 'efficiency'],
  'cls-culprits-insight':            ['accessibility', 'efficiency'],
  'viewport-insight':                ['accessibility', 'efficiency'],
  // SEO rules that also concern accessibility
  'image-alt':                       ['accessibility', 'visibility'],
  'link-text':                       ['accessibility', 'visibility'],
  'document-title':                  ['accessibility', 'visibility'],
  'http-status-code':                ['stability', 'visibility'],
  // Best-practices rules
  'geolocation-on-start':            ['conformity'],
  'notification-on-start':           ['conformity'],
  'third-party-cookies':             ['conformity'],
  'paste-preventing-inputs':         ['accessibility'],
  'image-aspect-ratio':              ['sobriety', 'efficiency'],
  'image-size-responsive':           ['sobriety', 'efficiency'],
  'doctype':                         ['stability'],
  'charset':                         ['stability'],
  'errors-in-console':               ['stability'],
  'deprecations':                    ['stability'],
  'valid-source-maps':               ['stability'],
  'inspector-issues':                ['stability'],
};

// Group-level overrides — only needed for best-practices sub-groups.
const GROUP_TO_SUB_PILLARS = {
  'best-practices-trust-safety':   ['stability', 'conformity'],
  'best-practices-ux':             ['accessibility', 'efficiency', 'sobriety'],
  'best-practices-browser-compat': ['stability', 'accessibility', 'visibility'],
  'best-practices-general':        ['stability', 'conformity'],
  'browser-compatibility':         ['stability', 'conformity'],
  'general':                       ['stability', 'conformity'],
};

// Category-level fallback.
const CATEGORY_TO_SUB_PILLARS = {
  'performance':    ['efficiency'],
  'accessibility':  ['accessibility'],
  'best-practices': ['conformity', 'stability'],
  'seo':            ['visibility'],
};

/** Resolves the sub-pillars of one PSI audit: rule id → group → category → []. */
export function getAuditSubPillars(id, group, category) {
  return RULE_SUB_PILLARS[id] ?? GROUP_TO_SUB_PILLARS[group] ?? CATEGORY_TO_SUB_PILLARS[category] ?? [];
}

const round = (sum, count) => Math.round(sum / count);

/** Share of passed audits (0–100) per sub-pillar, only for sub-pillars that have audits. */
export function psiSubPillarScores(audits) {
  const buckets = {};
  for (const audit of audits) {
    const value = audit.status === 'passed' ? 1 : 0;
    for (const sp of audit['sub-pillars'] ?? []) {
      (buckets[sp] ??= []).push(value);
    }
  }
  return Object.fromEntries(
    SUB_PILLARS.filter(sp => buckets[sp]).map(sp => [sp, round(buckets[sp].reduce((a, b) => a + b, 0) * 100, buckets[sp].length)]),
  );
}

const average = values => {
  const valid = values.filter(v => v != null);
  return valid.length ? round(valid.reduce((a, b) => a + b, 0), valid.length) : null;
};

/** Share of passed rules (0–100) among the ones that were decided; null when there is none. */
function passRate(rules = []) {
  const decided = rules.filter(r => r.status === 'passed' || r.status === 'failed');
  return decided.length ? round(decided.filter(r => r.status === 'passed').length * 100, decided.length) : null;
}

const catalogs = {
  greenit: new Map(GREENIT_RULES.map(r => [r.id, r['sub-pillars']])),
  opquast: new Map(OPQUAST_RULES.map(r => [r.id, r['sub-pillars']])),
};

/** Sub-pillars a GreenIT or Opquast rule votes for: the report carries them so a page can group the rules by sub-pillar. */
export const ruleSubPillars = (tool, id) => catalogs[tool].get(id) ?? [];

// Opquast is mostly judged by the AI. With only its programmatic rules (a few dozen) a sub-pillar would be
// scored on a handful of checks, so Opquast does not vote until enough of its 245 rules were decided.
const MIN_OPQUAST_RULES = 100;

/** Pass rate of the decided rules that belong to one sub-pillar (null when there is none). */
function ruleVote(rules = [], catalog, subPillar) {
  return passRate(rules.filter(r => catalog.get(r.id)?.includes(subPillar)));
}

/**
 * One vote per tool and per sub-pillar. PSI counts once: mobile and desktop are
 * averaged first. `input` = { psi: { mobile, desktop } (per-device sub-pillar
 * scores), securityHeaders: { rules }, axe: { rules }, ecoindex: { score },
 * greenit: rules[], opquast: rules[] }. Axe votes for accessibility, EcoIndex for
 * sobriety, security headers for stability; GreenIT and Opquast vote in every
 * sub-pillar their rules are linked to. Returns the 10 scores (0–100 or null).
 */
export function computeScores({ psi = {}, securityHeaders = null, axe = null, ecoindex = null, greenit = [], opquast = [] }) {
  const toolVote = {
    accessibility: passRate(axe?.rules),
    sobriety: ecoindex?.score,
    stability: passRate(securityHeaders?.rules),
  };
  const opquastCounts = opquast.filter(r => r.status === 'passed' || r.status === 'failed').length >= MIN_OPQUAST_RULES;
  const sub = {};
  for (const sp of SUB_PILLARS) {
    sub[sp] = average([
      average([psi.mobile?.[sp], psi.desktop?.[sp]]),
      toolVote[sp],
      ruleVote(greenit, catalogs.greenit, sp),
      opquastCounts ? ruleVote(opquast, catalogs.opquast, sp) : null,
    ]);
  }

  const responsibility = average([sub.accessibility, sub.sobriety]);
  const performance    = average([sub.efficiency, sub.visibility]);
  const security       = average([sub.stability, sub.conformity]);
  const quality        = average([responsibility, performance, security]);

  const scores = { ...sub, quality, responsibility, performance, security };
  return Object.fromEntries(SCORE_KEYS.map(k => [k, scores[k]]));
}

/** Letter grade for a 0–100 score (EcoIndex uses its own A–G scale, not this one). */
export function gradeOf(score) {
  if (score == null) return null;
  if (score >= 90) return 'A';
  if (score >= 75) return 'B';
  if (score >= 60) return 'C';
  if (score >= 45) return 'D';
  if (score >= 30) return 'E';
  return 'F';
}
