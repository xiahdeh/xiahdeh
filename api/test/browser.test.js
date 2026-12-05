import { test } from 'node:test';
import assert from 'node:assert/strict';
import { runBrowser } from '../src/tools/browser.js';

// Needs a Chromium: BROWSER_PATH=<chrome or msedge executable> npm test (in the Docker image, Playwright's own one is used).
const skip = !process.env.BROWSER_PATH && !process.env.PLAYWRIGHT_BROWSERS_PATH && 'pas de Chromium disponible';
const options = { timeoutMs: 15_000, browserPath: process.env.BROWSER_PATH };

test('runBrowser refuse de visiter une adresse privée (SSRF)', { skip }, async () => {
  for (const url of ['http://127.0.0.1/', 'http://localhost/', 'http://169.254.169.254/latest/meta-data/', 'http://[::1]/']) {
    await assert.rejects(runBrowser(url, options), /ERR_BLOCKED_BY_CLIENT/, url);
  }
});
