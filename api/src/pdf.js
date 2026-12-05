import { freemem } from 'node:os';
import { chromium } from 'playwright-core';

const MIN_FREE_BYTES = 300 * 1024 ** 2; // a print of static HTML is light, but the VPS is small: no PDF when memory is nearly gone
export const MAX_HTML_LENGTH = 900_000;

/** Thrown when no PDF can be made right now (another one is being made, or memory is short): the caller tries again later. */
export class PdfBusyError extends Error {
  constructor(reason) {
    super(`PDF indisponible : ${reason}`);
    this.code = 'busy';
  }
}

/**
 * Prints an HTML document to a PDF (A4). The HTML comes from a trusted caller (the site's own report page) but holds
 * text taken from scanned sites, so the page it is printed in cannot do anything: no JavaScript, and every request
 * except the `data:` URLs embedded in the document (fonts, logo) is refused. One PDF at a time.
 */
export function createPdfRenderer({ browserPath, timeoutMs, freeBytes = freemem }) {
  let busy = false;

  return async function renderPdf(html) {
    if (busy) throw new PdfBusyError('un autre PDF est en cours');
    if (freeBytes() < MIN_FREE_BYTES) throw new PdfBusyError('mémoire insuffisante');
    busy = true;

    let browser;
    try {
      browser = await chromium.launch({
        headless: true,
        executablePath: browserPath || undefined,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', '--disable-gpu'],
      });
      const deadline = setTimeout(() => browser.close().catch(() => {}), timeoutMs);
      try {
        const context = await browser.newContext({ javaScriptEnabled: false, serviceWorkers: 'block', acceptDownloads: false });
        await context.route('**/*', route => (route.request().url().startsWith('data:') ? route.continue() : route.abort('blockedbyclient')));
        const page = await context.newPage();
        await page.setContent(html, { waitUntil: 'load', timeout: timeoutMs });
        await page.emulateMedia({ media: 'print' });
        return await page.pdf({ format: 'A4', printBackground: true, preferCSSPageSize: true, timeout: timeoutMs });
      } finally {
        clearTimeout(deadline);
      }
    } finally {
      await browser?.close().catch(() => {});
      busy = false;
    }
  };
}
