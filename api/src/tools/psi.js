import { getAuditSubPillars } from '../scoring.js';

const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
const CATEGORIES = ['performance', 'accessibility', 'best-practices', 'seo'];
const SKIPPED_MODES = new Set(['notApplicable', 'manual', 'informative']);
const SKIPPED_AUDITS = new Set(['final-screenshot', 'screenshot-thumbnails']);
const MAX_DETAIL_ITEMS = 10;

const metric = audit => audit && {
  value: audit.numericValue || 0,
  display: audit.displayValue || '',
  score: audit.score === null ? null : Math.round((audit.score || 0) * 100),
  title: audit.title || '',
};

function simplifyDetails(audit) {
  const d = audit.details;
  if (!d?.items?.length) return null;
  const items = d.items.slice(0, MAX_DETAIL_ITEMS);

  if (d.type === 'opportunity') {
    return { items: items.map(i => ({ label: i.label || '', url: i.url || i.source?.url || '', wasted: i.wastedMs || 0 })) };
  }
  if (d.type === 'table') {
    const rows = items.map(i => {
      const row = {};
      if (i.node?.snippet)        row.html = i.node.snippet;
      if (i.node?.nodeLabel)      row.target = i.node.nodeLabel;
      if (i.url || i.source?.url) row.url = i.url || i.source.url;
      return row;
    }).filter(row => Object.keys(row).length > 0);
    return rows.length ? { items: rows } : null;
  }
  if (d.type === 'list') {
    return { items: items.map(i => ({ html: i.node?.snippet || (typeof i === 'string' ? i : ''), target: i.node?.nodeLabel || '' })) };
  }
  return null;
}

/** Normalises a raw Lighthouse result (LHR) into scores, metrics and scored audits. */
export function parseLhr(lhr) {
  const audits = lhr.audits || {};
  const categories = lhr.categories || {};

  // PSI's "accessibility" category is exposed as "ally" so it cannot collide with
  // the "accessibility" sub-pillar score stored next to it.
  const scores = Object.fromEntries(
    Object.entries(categories).map(([id, cat]) => [id === 'accessibility' ? 'ally' : id, Math.round((cat.score || 0) * 100)]),
  );

  const metrics = {
    fcp: metric(audits['first-contentful-paint']),
    lcp: metric(audits['largest-contentful-paint']),
    tbt: metric(audits['total-blocking-time']),
    cls: metric(audits['cumulative-layout-shift']),
    si:  metric(audits['speed-index']),
  };

  const byStatus = { failed: [], average: [], passed: [] };
  for (const [category, cat] of Object.entries(categories)) {
    for (const ref of cat.auditRefs || []) {
      const audit = audits[ref.id];
      if (!audit || audit.score === null || SKIPPED_MODES.has(audit.scoreDisplayMode) || SKIPPED_AUDITS.has(ref.id)) continue;
      const status = audit.score >= 0.9 ? 'passed' : audit.score >= 0.5 ? 'average' : 'failed';
      byStatus[status].push({
        id: ref.id,
        status,
        display: audit.displayValue || null,
        category,
        group: ref.group || null,
        title: audit.title || '',
        description: audit.description || '',
        details: simplifyDetails(audit),
        'sub-pillars': getAuditSubPillars(ref.id, ref.group, category),
      });
    }
  }

  return { scores, metrics, audits: [...byStatus.failed, ...byStatus.average, ...byStatus.passed] };
}

/** Runs one PageSpeed Insights analysis (Google's API; no local Lighthouse fallback). */
export async function runPsi(url, strategy, { apiKey, appOrigin, locale, timeoutMs }) {
  const params = new URLSearchParams({ url, strategy, locale: locale === 'en' ? 'en' : 'fr' });
  for (const category of CATEGORIES) params.append('category', category);
  if (apiKey) params.set('key', apiKey);

  const res = await fetch(`${ENDPOINT}?${params}`, {
    headers: appOrigin ? { Referer: appOrigin } : {},
    signal: AbortSignal.timeout(timeoutMs),
  });
  if (!res.ok) throw new Error(`PSI ${strategy} : HTTP ${res.status}`);
  const body = await res.json();
  if (!body.lighthouseResult) throw new Error(`PSI ${strategy} : réponse sans résultat Lighthouse`);
  return parseLhr(body.lighthouseResult);
}
