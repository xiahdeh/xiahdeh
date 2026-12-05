import { createRequire } from 'node:module';
import { chromium } from 'playwright-core';
import { resolvesToPublic } from '../urlGuard.js';

const AXE_SCRIPT = createRequire(import.meta.url).resolve('axe-core');
const AXE_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
const IMPACT_ORDER = ['critical', 'serious', 'moderate', 'minor'];
const MAX_ITEMS_PER_RULE = 10;
const MAX_HTML_LENGTH = 300;
const SETTLE_MS = 3_000; // same pauses as the reference EcoIndex scraper: lazy content needs time to load

// A recent desktop Chrome: a headless user agent makes some sites serve a stripped-down page.
const userAgent = browser => `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/${browser.version().split('.')[0]}.0.0.0 Safari/537.36`;

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

/** Counts the nodes EcoIndex counts: every element except the SVG descendants. Runs in the page. */
function measurePage() {
  const svgDescendants = document.evaluate('//*[local-name()="svg"]//*', document, null, XPathResult.ORDERED_NODE_SNAPSHOT_TYPE, null).snapshotLength;
  // Images drawn much smaller than their file (client-side resizing wastes bytes).
  const oversizedImages = Array.from(document.images).filter(img => img.complete
    && img.naturalWidth > 0 && img.offsetWidth >= 20 && img.offsetHeight > 0
    && Math.max(img.naturalWidth / img.offsetWidth, img.naturalHeight / img.offsetHeight) > 2.5).length;
  return { dom: document.querySelectorAll('*').length - svgDescendants, oversizedImages };
}

/** Runs axe-core in the page. The raw result is reduced there, before it crosses to Node. */
function runAxe({ tags, maxItems, maxHtml }) {
  const items = nodes => nodes.slice(0, maxItems).map(n => ({
    html: (n.html || '').slice(0, maxHtml),
    target: Array.isArray(n.target) ? n.target.join(' > ') : String(n.target || ''),
  }));
  return window.axe.run({ runOnly: tags, resultTypes: ['violations', 'passes', 'incomplete'] }).then(results => ({
    violations: results.violations.map(v => ({ id: v.id, title: v.help, url: v.helpUrl, impact: v.impact, count: v.nodes.length, items: items(v.nodes) })),
    passes: results.passes.map(p => ({ id: p.id, title: p.help, url: p.helpUrl || '', count: p.nodes.length })),
    incomplete: results.incomplete.map(v => ({ id: v.id, title: v.help, url: v.helpUrl || '', impact: v.impact, count: v.nodes.length, items: items(v.nodes) })),
  }));
}

/** One finished request, reduced to what the EcoIndex and GreenIT rules read. Never throws: a missing piece is just absent. */
async function describeRequest(request) {
  const [sizes, response] = await Promise.all([request.sizes().catch(() => null), request.response().catch(() => null)]);
  const headers = await response?.allHeaders().catch(() => ({})) ?? {};
  const url = request.url();
  return {
    url,
    host: new URL(url).hostname,
    type: request.resourceType(),
    status: response?.status() ?? 0,
    httpVersion: await response?.httpVersion().catch(() => '') ?? '',
    mimeType: String(headers['content-type'] ?? '').split(';')[0].trim().toLowerCase(),
    contentEncoding: headers['content-encoding'] ?? null,
    cacheControl: headers['cache-control'] ?? null,
    setCookie: 'set-cookie' in headers,
    transferBytes: sizes ? Math.max(0, sizes.responseBodySize) + Math.max(0, sizes.responseHeadersSize) : 0,
  };
}

function buildAxeReport({ violations, passes, incomplete }) {
  const severity = impact => IMPACT_ORDER.indexOf(impact) === -1 ? IMPACT_ORDER.length : IMPACT_ORDER.indexOf(impact);
  const failed = violations.map(v => ({ ...v, status: 'failed' })).sort((a, b) => severity(a.impact) - severity(b.impact));
  return {
    rules: [...failed, ...passes.map(p => ({ ...p, status: 'passed' })), ...incomplete.map(i => ({ ...i, status: 'incomplete' }))],
    scores: { failed: violations.length, passed: passes.length, incomplete: incomplete.length },
  };
}

/**
 * Opens the page once in headless Chromium and measures what EcoIndex and axe-core need:
 * DOM size, requests and transferred bytes (compressed, cross-origin frames included),
 * then the accessibility audit. The scanned page is hostile input, so every request the
 * browser makes (the page, its redirects, sub-resources) must resolve to public addresses,
 * and service workers, downloads and WebSockets are off.
 */
export async function runBrowser(url, { timeoutMs, browserPath, signal }) {
  const browser = await chromium.launch({
    headless: true,
    executablePath: browserPath || undefined,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', '--disable-gpu'],
  });
  const closeBrowser = () => browser.close().catch(() => {});
  // Safety net for a page that hangs the renderer: the whole visit gets a hard deadline. A canceled scan frees the memory at once.
  const deadline = setTimeout(closeBrowser, timeoutMs * 3);
  signal?.addEventListener('abort', closeBrowser, { once: true });
  if (signal?.aborted) closeBrowser();

  try {
    const context = await browser.newContext({
      viewport: { width: 1920, height: 1080 },
      userAgent: userAgent(browser),
      ignoreHTTPSErrors: true,
      bypassCSP: true, // lets the axe script run on pages with a strict Content-Security-Policy
      serviceWorkers: 'block',
      acceptDownloads: false,
    });

    const hosts = new Map(); // hostname → Promise<boolean>, one DNS check per host
    const isPublicHost = host => {
      if (!hosts.has(host)) hosts.set(host, resolvesToPublic(host));
      return hosts.get(host);
    };
    await context.route('**/*', async route => {
      const target = new URL(route.request().url());
      if ((target.protocol === 'http:' || target.protocol === 'https:') && await isPublicHost(target.hostname)) return route.continue();
      return route.abort('blockedbyclient');
    });
    await context.routeWebSocket(/.*/, ws => ws.close());

    // Every finished request: compressed bytes on the wire (headers + body), as the EcoIndex scraper counts them, and what GreenIT needs.
    const requests = [];
    context.on('requestfinished', request => {
      if (!request.url().startsWith('data:')) requests.push(describeRequest(request));
    });

    const page = await context.newPage();
    const response = await page.goto(url, { timeout: timeoutMs, waitUntil: 'load' });
    if (!response?.ok()) throw new Error(`HTTP ${response?.status() ?? 'inconnu'}`);

    await sleep(SETTLE_MS);
    await page.keyboard.press('ArrowDown');
    await page.evaluate(() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' }));
    await sleep(SETTLE_MS);

    const { dom, oversizedImages } = await page.evaluate(measurePage);
    await page.addScriptTag({ path: AXE_SCRIPT });
    const axe = buildAxeReport(await page.evaluate(runAxe, { tags: AXE_TAGS, maxItems: MAX_ITEMS_PER_RULE, maxHtml: MAX_HTML_LENGTH }));

    const resources = await Promise.all(requests);
    return { dom, requests: resources.length, sizeKb: resources.reduce((sum, r) => sum + r.transferBytes, 0) / 1000, oversizedImages, axe, resources };
  } finally {
    clearTimeout(deadline);
    signal?.removeEventListener('abort', closeBrowser);
    await closeBrowser();
  }
}
