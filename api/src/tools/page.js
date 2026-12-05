import { safeRequest } from '../http.js';

const MAX_HTML_BYTES = 3 * 1024 * 1024;
const MOBILE_USER_AGENT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
const W3C_VALIDATOR = 'https://validator.w3.org/nu/';
const GREEN_WEB_CHECK = 'https://api.thegreenwebfoundation.org/greencheck/';

/** Runs a probe; a network failure is "unknown" (null), never a false verdict. */
const attempt = async probe => { try { return await probe(); } catch { return null; } };

const text = response => (response?.body ? response.body.toString('utf8') : '');

/** W3C Nu validator (public, no key): number of markup errors. null when it could not answer. */
async function validateMarkup(url, timeoutMs) {
  const res = await fetch(`${W3C_VALIDATOR}?${new URLSearchParams({ doc: url, out: 'json' })}`, {
    headers: { 'user-agent': 'XiahdehScan/2 (+https://www.xiahdeh.com)' },
    signal: AbortSignal.timeout(timeoutMs),
  });
  if (!res.ok) return null;
  const { messages = [] } = await res.json();
  return { errorCount: messages.filter(m => m.type === 'error').length };
}

/** The Green Web Foundation (public, no key): is the host listed as green? null when unknown. */
async function checkGreenHosting(hostname, timeoutMs) {
  const res = await fetch(`${GREEN_WEB_CHECK}${encodeURIComponent(hostname)}`, { signal: AbortSignal.timeout(timeoutMs) });
  if (!res.ok) return null;
  const body = await res.json();
  return typeof body.green === 'boolean' ? body.green : null;
}

/** robots.txt, sitemap, 404 page, www / non-www, language negotiation and mobile redirect. Each probe is true / false / null (unknown). */
async function collectProbes(url, timeoutMs) {
  const { origin, hostname, protocol } = new URL(url);
  const get = (target, options = {}) => safeRequest(target, { readBody: true, decode: true, maxBytes: 200_000, timeoutMs, ...options });
  const robots = attempt(() => get(`${origin}/robots.txt`));

  const [www, robotsTxt, sitemap, notFound, acceptLanguage, noMobileRedirect] = await Promise.all([
    attempt(async () => {
      const alt = hostname.startsWith('www.') ? hostname.slice(4) : `www.${hostname}`;
      return (await safeRequest(`${protocol}//${alt}/`, { timeoutMs })).status < 400;
    }),
    robots.then(r => (r ? r.status === 200 && r.body.length > 0 : null)),
    attempt(async () => {
      const [map, robotsResponse] = await Promise.all([safeRequest(`${origin}/sitemap.xml`, { timeoutMs }), robots]);
      return map.status === 200 || /^Sitemap:/mi.test(text(robotsResponse));
    }),
    // a page that does not exist must answer 404, with a real page around the message
    attempt(async () => {
      const r = await get(`${origin}/__probe404_${Date.now()}`);
      return { returns404: r.status === 404, custom404: r.status === 404 && r.body.length > 500 && /<html/i.test(text(r)) };
    }),
    // the server adapts to the browser language
    attempt(async () => {
      const r = await safeRequest(url, { headers: { 'accept-language': 'en-US,en;q=0.9' }, timeoutMs, maxRedirects: 3 });
      return String(r.headers.vary ?? '').toLowerCase().includes('accept-language') || Boolean(r.headers['content-language']);
    }),
    // no automatic redirect to another host for mobile visitors
    attempt(async () => {
      const r = await safeRequest(url, { headers: { 'user-agent': MOBILE_USER_AGENT }, timeoutMs, maxRedirects: 3 });
      return new URL(r.url).hostname === hostname;
    }),
  ]);

  return { www, robotsTxt, sitemap, returns404: notFound?.returns404 ?? null, custom404: notFound?.custom404 ?? null, acceptLanguage, noMobileRedirect };
}

/**
 * Fetches the page the way a visitor's browser would (compressed, redirects followed) and runs the
 * cheap server-side probes that the GreenIT and Opquast rules need, plus two public lookups (W3C
 * validator, green hosting). Only the page itself is required: a failed probe is `null` ("unknown")
 * and the rules that need it stay unevaluated.
 */
export async function collectPage(url, { timeoutMs }) {
  const probeTimeout = Math.min(timeoutMs, 8_000);
  const [main, probes, w3c, greenHost] = await Promise.all([
    safeRequest(url, { readBody: true, decode: true, maxBytes: MAX_HTML_BYTES, timeoutMs }),
    collectProbes(url, probeTimeout),
    attempt(() => validateMarkup(url, timeoutMs)),
    attempt(() => checkGreenHosting(new URL(url).hostname, probeTimeout)),
  ]);

  const { headers } = main;
  return {
    status: main.status,
    redirects: main.redirects,
    html: text(main),
    headers: {
      'content-type': headers['content-type'] ?? null,
      'content-language': headers['content-language'] ?? null,
    },
    probes: {
      ...probes,
      compression: Boolean(headers['content-encoding']),
      cache: Boolean(headers['cache-control']),
      charset: String(headers['content-type'] ?? '').includes('charset'),
    },
    w3c,
    greenHost,
  };
}
