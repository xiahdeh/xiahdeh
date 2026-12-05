import { safeRequest } from '../http.js';
import { ALL_RULES } from './greenitRules.js';

// GreenIT: the 119 practices of the "Référentiel Web Écoresponsable" (rweb.greenit.fr). Most of them concern
// design, backend, infrastructure or team process, which no public URL scan can observe: those are `skip`
// in the catalogue and stay 'skipped' (no score). The ~34 `auto` rules are measured here from data the
// other steps already collected: the browser's requests, the page HTML and server probes, PageSpeed
// audits and the security headers. A rule that cannot be decided (missing data) is 'skipped', never 'failed'.
//
// Every result is { id, status, value?, limit?, details? }: the measured value and its threshold are
// language-neutral numbers or short identifiers; the wording belongs to whoever displays the report.

const ANALYTICS = ['google-analytics.com', 'googletagmanager.com', 'analytics.google.com', 'hotjar.com', 'matomo', 'piwik',
  'mixpanel.com', 'segment.com', 'clarity.ms', 'facebook.net/tr', 'plausible.io', 'fathom'];
const CDN = ['cloudflare', 'cloudfront.net', 'fastly.net', 'akamai', 'akamaized.net', 'jsdelivr.net', 'unpkg.com', 'cdn.', 'stackpath', 'bunnycdn.com', 'kxcdn.com'];
const SOCIAL_WIDGETS = ['connect.facebook.net', 'platform.twitter.com', 'apis.google.com/js/plusone', 'assets.pinterest.com', 'platform.linkedin.com'];
const STATIC_FILE = /\.(css|js|png|jpe?g|gif|svg|woff2?|ttf|otf|ico)(\?|$)/i;
const MAX_DETAILS = 5;
const GIF_SAMPLE = 5;
const GIF_PROBE_BYTES = 64 * 1024;

/** A GIF is animated when it holds at least two Graphic Control Extension blocks (21 F9 04). null when inconclusive. */
async function isAnimatedGif(url) {
  try {
    const res = await safeRequest(url, { readBody: true, maxBytes: GIF_PROBE_BYTES, timeoutMs: 8_000, headers: { range: `bytes=0-${GIF_PROBE_BYTES - 1}` } });
    if (res.status !== 200 && res.status !== 206) return null;
    let blocks = 0;
    for (let i = 0; i < res.body.length - 3 && blocks < 2; i++) {
      if (res.body[i] === 0x21 && res.body[i + 1] === 0xf9 && res.body[i + 2] === 0x04) blocks++;
    }
    return blocks >= 2;
  } catch {
    return null;
  }
}

const countSyllables = word => (word.toLowerCase().match(/[aeiouyàâäéèêëïîôöùûü]+/g) ?? [word]).length;

const visibleText = html => html
  .replace(/<script[\s\S]*?<\/script>/gi, ' ')
  .replace(/<style[\s\S]*?<\/style>/gi, ' ')
  .replace(/<[^>]+>/g, ' ')
  .replace(/&(amp|nbsp|quot|#039|#x27);/g, ' ')
  .replace(/\s+/g, ' ')
  .trim();

/** Flesch reading ease (Kandel–Moles for French), 0–100; null when there is too little text to judge. */
function readability(html, french) {
  const text = visibleText(html);
  const words = text.split(' ').filter(w => /[a-zàâäéèêëïîôöùûü]/i.test(w));
  if (words.length < 30) return null;
  const sentences = Math.max(1, (text.match(/[.!?]+/g) ?? []).length);
  const perSentence = words.length / sentences;
  const perWord = words.reduce((sum, w) => sum + countSyllables(w), 0) / words.length;
  const raw = french ? 207 - 1.015 * perSentence - 73.6 * perWord : 206.835 - 1.015 * perSentence - 84.6 * perWord;
  return Math.max(0, Math.min(100, Math.round(raw)));
}

/**
 * Evaluates the GreenIT rules. `page` (HTML, headers, probes, W3C, green hosting), `browser` (requests of the visit),
 * `securityHeaders` and `psi` ([mobile, desktop] parsed audits) are each optional: a rule whose data is missing stays 'skipped'.
 */
export async function evaluateGreenit({ page, browser, securityHeaders, psi = [] }) {
  const html = page?.html ?? '';
  const requests = browser?.resources ?? [];
  const french = /^fr\b/i.test(page?.headers?.['content-language'] ?? '') || /<html[^>]+lang=["']fr/i.test(html);
  const audits = psi.flatMap(p => p?.audits ?? []);
  const audit = ids => audits.filter(a => ids.includes(a.id));

  const results = new Map(ALL_RULES.map(r => [r.id, { id: r.id, status: 'skipped' }]));
  /** ok = true / false decides the rule; null or undefined leaves it 'skipped'. */
  const decide = (id, ok, extra = {}) => {
    if (ok === null || ok === undefined) return;
    results.set(id, { id, status: ok ? 'passed' : 'failed', ...extra });
  };

  const ofType = (...needles) => requests.filter(r => needles.some(n => r.mimeType.includes(n)));
  const css = ofType('text/css');
  const scripts = ofType('javascript', 'ecmascript');
  const fonts = ofType('font', 'woff', 'ttf', 'otf');
  const gifs = requests.filter(r => r.mimeType.includes('gif') || /\.gif(\?|$)/i.test(r.url));
  const hosts = new Set(requests.map(r => r.host));
  const staticFiles = requests.filter(r => STATIC_FILE.test(r.url));
  const hasRequests = requests.length > 0;
  const hasHtml = html !== '';

  // ── Design ──
  // 21: API calls (JSON / XML) with a caching strategy
  if (hasRequests) {
    const api = ofType('json', 'xml');
    const uncached = api.filter(r => !r.cacheControl);
    decide(21, uncached.length === 0, { value: uncached.length, limit: 0 });
  }

  // ── Development ──
  if (hasHtml) {
    decide(31, /<link[^>]+media=["'][^"']*print[^"']*["'][^>]*>/i.test(html) || /@media\s+print/i.test(html)); // print stylesheet
    decide(33, !(/<(embed|object)[^>]+(pdf|docx?|xlsx?)/i.test(html) || /<iframe[^>]+src=["'][^"']*\.(pdf|docx?|xlsx?)/i.test(html))); // no document shown inline

    const bigInline = [...html.matchAll(/<(?:style|script)(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/(?:style|script)>/gi)].filter(m => m[1].trim().length > 1000);
    decide(42, bigInline.length <= 2, { value: bigInline.length, limit: 2 }); // CSS / JS kept out of the page

    const media = [...html.matchAll(/<(img|iframe)\b[^>]*>/gi)];
    const eager = media.filter(m => !/loading=["']lazy["']/i.test(m[0]));
    const lazyOk = media.length === 0 || eager.length / media.length <= 0.3;
    for (const id of [46, 51]) decide(id, lazyOk, { value: eager.length, limit: Math.floor(media.length * 0.3) }); // lazy loading

    decide(55, !/<canvas\b/i.test(html), { value: (html.match(/<canvas\b/gi) ?? []).length, limit: 0 });
    const widgets = SOCIAL_WIDGETS.filter(sig => html.includes(sig));
    decide(59, widgets.length === 0, { value: widgets.length, limit: 0, details: widgets });
    // A Service Worker is a reliable positive sign; its absence on one page load proves nothing, so this never fails.
    if (/serviceWorker\s*\.\s*register/i.test(html)) decide(60, true);
  }
  if (hasRequests) {
    decide(32, fonts.length <= 2, { value: fonts.length, limit: 2 });
    decide(35, css.length <= 10, { value: css.length, limit: 10 });
    decide(36, css.length <= 5, { value: css.length, limit: 5 });
    decide(47, requests.length <= 40, { value: requests.length, limit: 40 });
    const text = ofType('text/css', 'javascript', 'ecmascript', 'text/html', 'svg');
    const plain = text.filter(r => !r.contentEncoding);
    decide(76, plain.length === 0, { value: plain.length, limit: 0, details: plain.slice(0, MAX_DETAILS).map(r => r.url) });
  }
  if (typeof browser?.oversizedImages === 'number') decide(48, browser.oversizedImages === 0, { value: browser.oversizedImages, limit: 0 });
  const imageAudits = audit(['uses-optimized-images', 'modern-image-formats', 'uses-webp-images', 'efficient-animated-content']);
  if (imageAudits.length) decide(49, imageAudits.every(a => a.status === 'passed'));
  const tbt = psi.map(p => p?.metrics?.tbt?.value).find(v => typeof v === 'number');
  if (typeof tbt === 'number') decide(53, tbt <= 200, { value: Math.round(tbt), limit: 200 });
  if (page?.w3c) decide(61, page.w3c.errorCount === 0, { value: page.w3c.errorCount, limit: 0 });
  const minifyAudits = audit(['unminified-css', 'unminified-javascript']);
  if (minifyAudits.length) decide(77, minifyAudits.every(a => a.status === 'passed'));

  // ── Production ──
  if (hasRequests) {
    const cdn = CDN.some(sig => [...hosts].some(h => h.includes(sig)) || html.includes(sig));
    decide(70, cdn);
    const cacheable = staticFiles.filter(r => !/\.html?(\?|$)/i.test(r.url));
    const uncached = cacheable.filter(r => !r.cacheControl);
    decide(75, uncached.length === 0, { value: uncached.length, limit: 0, details: uncached.slice(0, MAX_DETAILS).map(r => r.url) });
    decide(78, css.length <= 2 && scripts.length <= 2, { value: css.length + scripts.length, limit: 4 });
    const cookied = new Set(staticFiles.filter(r => r.setCookie).map(r => r.host));
    decide(81, cookied.size <= 1, { value: cookied.size, limit: 1 });
    decide(82, hosts.size <= 5, { value: hosts.size, limit: 5, details: [...hosts].slice(0, 10) });
    const http1 = requests.filter(r => /^(?:http\/)?1(?:\.|$)/i.test(r.httpVersion));
    decide(83, http1.length === 0, { value: http1.length, limit: 0 });
  }
  if (typeof page?.probes?.cache === 'boolean') decide(74, page.probes.cache);
  const hsts = securityHeaders?.rules?.find(r => r.id === 'strict-transport-security');
  if (hsts) decide(84, hsts.present, { details: hsts.value?.includes('preload') ? ['preload'] : [] });
  if (hasHtml) decide(88, !/\b(Warning|Notice|Deprecated|Fatal error)\b:.{0,80}\bon line\b/i.test(html)); // server errors leaking into the page
  if (typeof page?.greenHost === 'boolean') decide(96, page.greenHost);

  // ── Usage ──
  if (hasRequests) {
    if (gifs.length === 0) {
      decide(99, true, { value: 0, limit: 0 });
    } else {
      const animated = await Promise.all(gifs.slice(0, GIF_SAMPLE).map(g => isAnimatedGif(g.url)));
      if (animated.some(a => a !== null)) decide(99, !animated.includes(true), { value: animated.filter(Boolean).length, limit: 0 });
    }
    const analytics = ANALYTICS.filter(sig => html.includes(sig) || requests.some(r => r.url.includes(sig)));
    decide(111, analytics.length <= 1, { value: analytics.length, limit: 1, details: analytics });
  }
  if (hasHtml) {
    const players = [...(html.match(/<video\b[^>]*>/gi) ?? []), ...(html.match(/<audio\b[^>]*>/gi) ?? [])];
    if (players.length) decide(106, !players.some(tag => /\bautoplay\b/i.test(tag)), { value: players.filter(tag => /\bautoplay\b/i.test(tag)).length, limit: 0 });
    const ease = readability(html, french);
    if (ease !== null) decide(110, ease >= 60, { value: ease, limit: 60 });
  }

  // ── Support ──
  if (typeof page?.redirects === 'number') decide(112, page.redirects <= 1, { value: page.redirects, limit: 1 });

  return ALL_RULES.map(r => results.get(r.id));
}
