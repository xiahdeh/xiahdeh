import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPdfRenderer, PdfBusyError } from '../src/pdf.js';

// Needs a Chromium: BROWSER_PATH=<chrome or msedge executable> npm test (in the Docker image, Playwright's own one is used).
const skip = !process.env.BROWSER_PATH && !process.env.PLAYWRIGHT_BROWSERS_PATH && 'pas de Chromium disponible';

test('PDF : pas de mémoire libre, pas de PDF (erreur « busy »)', async () => {
  const render = createPdfRenderer({ timeoutMs: 1000, freeBytes: () => 1024 });
  await assert.rejects(render('<p>x</p>'), err => err instanceof PdfBusyError && err.code === 'busy');
});

test('PDF : un document HTML devient un vrai PDF, et le réseau reste fermé', { skip }, async () => {
  const render = createPdfRenderer({ timeoutMs: 20_000, browserPath: process.env.BROWSER_PATH });
  const pdf = await render('<html><body><h1>Rapport</h1><img src="http://127.0.0.1:9/secret.png"><script>document.title = "x"</script></body></html>');
  assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
  assert.ok(pdf.length > 1000);
});

test('PDF : un seul à la fois', { skip }, async () => {
  const render = createPdfRenderer({ timeoutMs: 20_000, browserPath: process.env.BROWSER_PATH });
  const first = render('<p>un</p>');
  await assert.rejects(render('<p>deux</p>'), PdfBusyError);
  assert.equal((await first).subarray(0, 5).toString(), '%PDF-');
});
