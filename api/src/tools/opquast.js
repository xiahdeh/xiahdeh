import { ALL_RULES } from './opquastRules.js';

// Opquast: 245 rules of the "Qualité Web" checklist. They are decided in two ways: programmatically, from the
// page HTML and the server probes collected by `page.js` (this file), and by Gemini for the many rules that need
// a reading of the content (see gemini.js). A rule neither of them can decide is 'skipped': it never counts.
//
// Every result is { id, status, ai, value?, details? }: neutral data, the wording belongs to whoever displays it.

const MAX_SNIPPETS = 5;
const SNIPPET_LENGTH = 200;

const snippet = (text, length = SNIPPET_LENGTH) => {
  const flat = text.trim().replace(/\s+/g, ' ');
  return flat.length > length ? `${flat.slice(0, length)}…` : flat;
};

/** True when the code is on a few long lines (no indentation or line breaks left). */
const isMinified = body => {
  const code = body.trim();
  return code.length < 50 || (code.match(/\n/g) ?? []).length / code.length < 0.003;
};

const VIEWPORT_ZOOM_BLOCKED = [
  /<meta[^>]*name=["']viewport["'][^>]*content=["'][^"']*(user-scalable\s*=\s*no|maximum-scale\s*=\s*0?1(?!\d))/i,
  /<meta[^>]*content=["'][^"']*(user-scalable\s*=\s*no|maximum-scale\s*=\s*0?1(?!\d))[^"']*["'][^>]*name=["']viewport["']/i,
];
const NEW_WINDOW_SIGNAL = /(?:aria-label|title)=["'][^"']*(?:nouvel|nouvelle|nouveau|new\s*(?:window|tab|onglet)|ouvre)/i;

/**
 * Everything the raw HTML tells about the rules. Each verdict is true / false, or null when the page has
 * nothing to judge (no video, no heading…): null leaves the rule 'skipped'. `nodes` keeps a few offending excerpts.
 */
export function analyzeHtml(html) {
  const nodes = {};
  const excerpts = (key, items) => { nodes[key] = items.slice(0, MAX_SNIPPETS).map(item => snippet(item)); };

  const styleBlocks = [...html.matchAll(/<style(\b[^>]*)>([\s\S]*?)<\/style>/gi)].map(m => m[2]).filter(b => b.trim().length > 50);
  const scriptBlocks = [...html.matchAll(/<script(\b[^>]*)>([\s\S]*?)<\/script>/gi)]
    .filter(m => { const attrs = m[1].toLowerCase(); return !attrs.includes('src=') && !attrs.includes('application/ld+json'); })
    .map(m => m[2]).filter(b => b.trim().length > 100);
  excerpts('nonMinifiedStyles', styleBlocks.filter(b => !isMinified(b)));
  excerpts('nonMinifiedScripts', scriptBlocks.filter(b => !isMinified(b)));

  const videos = html.match(/<video\b[^>]*>/gi) ?? [];
  const audios = html.match(/<audio\b[^>]*>/gi) ?? [];
  excerpts('autoplayVideos', videos.filter(t => /\bautoplay\b/i.test(t)));
  excerpts('autoplayAudios', audios.filter(t => /\bautoplay\b/i.test(t)));

  const blankLinks = html.match(/<a\b[^>]*target=["']_blank["'][^>]*>/gi) ?? [];
  const unsignalled = blankLinks.filter(tag => !NEW_WINDOW_SIGNAL.test(tag));
  excerpts('unsignalledNewWindowLinks', unsignalled);

  const anchors = [...html.matchAll(/<a\b[^>]*>([\s\S]*?)<\/a>/gi)];
  const emptyAnchors = anchors.filter(m => {
    if (/aria-label=["'][^"']+["']/i.test(m[0])) return false;
    return !m[1].replace(/<[^>]+>/g, '').trim() && !/<img[^>]+alt=["'][^"']+["']/i.test(m[1]);
  });
  excerpts('emptyLinks', emptyAnchors.map(m => m[0]));

  const seen = new Set();
  const duplicated = new Set();
  for (const [, id] of html.matchAll(/\bid=["']([^"'\s]+)["']/gi)) {
    const key = id.toLowerCase();
    (seen.has(key) ? duplicated : seen).add(key);
  }
  nodes.duplicateIds = [...duplicated].slice(0, 10).map(id => `id="${id}"`);

  const levels = [...html.matchAll(/<h([1-6])\b[^>]*>/gi)].map(m => Number(m[1]));
  const h1Count = levels.filter(level => level === 1).length;
  const skips = levels.flatMap((level, i) => (i > 0 && level > levels[i - 1] + 1 ? [`H${levels[i - 1]} → H${level}`] : []));
  nodes.headingSkips = skips.slice(0, 10);

  // Forms: every visible input needs a label; e-mail and phone fields need their own input type.
  let inputsLabeled = null;
  let appropriateTypes = null;
  if (/<form\b/i.test(html)) {
    const inputs = [...html.matchAll(/<input\b([^>]*)>/gi)];
    const visible = inputs.filter(m => !/type=["'](?:hidden|submit|button|image|reset)["']/i.test(m[1]));
    if (visible.length) {
      const unlabeled = visible.filter(m => {
        const attrs = m[1];
        if (/aria-(?:label|labelledby)=["'][^"']+["']/i.test(attrs) || /\btitle=["'][^"']+["']/i.test(attrs)) return false;
        const id = attrs.match(/\bid=["']([^"']+)["']/i)?.[1];
        if (id) return !new RegExp(`<label[^>]+for=["']${id.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}["']`, 'i').test(html);
        const position = html.indexOf(m[0]); // no id: is the field wrapped in a <label>? (heuristic)
        return !/<label\b/i.test(html.slice(Math.max(0, position - 200), position)) || !/<\/label>/i.test(html.slice(position + m[0].length, position + m[0].length + 20));
      });
      inputsLabeled = unlabeled.length === 0;
      excerpts('unlabeledInputs', unlabeled.map(m => m[0]));
    }
    const emailFields = inputs.filter(m => /(?:name|id|placeholder|autocomplete)=["'][^"']*(?:e[-_]?mail|courriel)/i.test(m[1]));
    const phoneFields = inputs.filter(m => /(?:name|id|placeholder|autocomplete)=["'][^"']*(?:tel|phone|t[ée]l[ée]phone|mobile|portable)/i.test(m[1]));
    if (emailFields.length + phoneFields.length) {
      const wrong = [...emailFields.filter(m => !/type=["']email["']/i.test(m[1])), ...phoneFields.filter(m => !/type=["']tel["']/i.test(m[1]))];
      appropriateTypes = wrong.length === 0;
      excerpts('wrongTypeInputs', wrong.map(m => m[0]));
    }
  }

  const top = html.slice(0, 5000);
  const verdicts = {
    printStyles: /<link[^>]+media=["'][^"']*print[^"']*["'][^>]*>/i.test(html) || /@media\s+print/i.test(html),
    stylesMinified: styleBlocks.length ? styleBlocks.every(isMinified) : null,
    scriptsMinified: scriptBlocks.length ? scriptBlocks.every(isMinified) : null,
    htmlLang: /^[\s\S]{0,300}<html[^>]+\blang=["'][a-z]{2}/i.test(html),
    zoomNotBlocked: !VIEWPORT_ZOOM_BLOCKED.some(re => re.test(html)),
    hasFavicon: /<link[^>]+rel=["'][^"']*\bicon\b[^"']*["'][^>]*>/i.test(html) || /rel=["'](?:shortcut icon|apple-touch-icon)["']/i.test(html),
    videoAutoplay: videos.length ? !videos.some(t => /\bautoplay\b/i.test(t)) : null,
    audioAutoplay: audios.length ? !audios.some(t => /\bautoplay\b/i.test(t)) : null,
    newWindowWarning: blankLinks.length ? unsignalled.length === 0 : null,
    noEmptyLinks: anchors.length ? emptyAnchors.length === 0 : null,
    noDuplicateIds: seen.size ? duplicated.size === 0 : null,
    headingsPresent: levels.length ? true : null,
    singleH1: levels.length ? h1Count === 1 : null,
    noHeadingSkips: levels.length > 1 ? skips.length === 0 : null,
    inputsLabeled,
    appropriateTypes,
    hasSearchField: /<input[^>]+type=["']search["']/i.test(html) || /role=["']search["']/i.test(html),
    hasSkipLinks: /<a\b[^>]+href=["']#(?:main|content|contenu|nav|skip|principal)[^"']*["']/i.test(top) || /class=["'][^"']*\bskip[-_]?(?:link|nav|to|content)\b/i.test(top),
    cookieConsent: /(?:tarteaucitron|axeptio|cookiebot|orejime|didomi|klaro|cookielaw|CookieControl)/i.test(html)
      || /(?:class|id)=["'][^"']*(?:cookie[-_](?:banner|bar|notice|consent|popup|modal)|gdpr|rgpd[-_](?:banner|popup))/i.test(html),
  };
  return { verdicts, nodes, h1Count };
}

/**
 * Programmatic Opquast verdicts: every rule of the catalogue, 'skipped' unless the page HTML or a server
 * probe decides it. `ai` (rules decided by Gemini, same shape) is merged first, the programmatic verdicts
 * keep the final word on the rules they decide.
 */
export function evaluateOpquast({ page, ai = [] }) {
  const results = new Map(ALL_RULES.map(r => [r.id, { id: r.id, status: 'skipped', ai: false }]));
  for (const rule of ai) if (results.has(rule.id)) results.set(rule.id, { ...rule, ai: true });

  const decide = (id, ok, extra = {}) => {
    if (ok === null || ok === undefined) return;
    results.set(id, { id, status: ok ? 'passed' : 'failed', ai: false, ...extra });
  };
  const withDetails = (details, failed) => (failed && details?.length ? { details } : {});

  const probes = page?.probes ?? {};
  const serverRules = { 218: probes.www, 219: probes.robotsTxt, 220: probes.sitemap, 222: probes.returns404, 223: probes.custom404,
    226: probes.compression, 227: probes.cache, 228: probes.charset, 135: probes.acceptLanguage, 221: probes.noMobileRedirect };
  for (const [id, ok] of Object.entries(serverRules)) decide(Number(id), ok);

  if (page?.html) {
    const { verdicts: v, nodes: n, h1Count } = analyzeHtml(page.html);
    const htmlRules = [
      [2, v.hasFavicon], [239, v.hasFavicon], [69, v.inputsLabeled, n.unlabeledInputs], [95, v.appropriateTypes, n.wrongTypeInputs],
      [124, v.videoAutoplay, n.autoplayVideos], [125, v.audioAutoplay, n.autoplayAudios], [130, v.htmlLang], [136, v.noEmptyLinks, n.emptyLinks],
      [146, v.newWindowWarning, n.unsignalledNewWindowLinks], [164, v.hasSkipLinks], [193, v.zoomNotBlocked], [195, v.printStyles],
      [229, v.stylesMinified, n.nonMinifiedStyles], [230, v.scriptsMinified, n.nonMinifiedScripts], [232, v.noDuplicateIds, n.duplicateIds],
      [236, v.noHeadingSkips, n.headingSkips], [238, v.headingsPresent],
    ];
    for (const [id, ok, details] of htmlRules) decide(id, ok, withDetails(details, ok === false));
    decide(237, v.singleH1, { value: h1Count });
    // Custom implementations exist, so these two only ever pass.
    if (v.hasSearchField) decide(153, true);
    if (v.cookieConsent) decide(16, true);
  }

  return ALL_RULES.map(r => results.get(r.id));
}
