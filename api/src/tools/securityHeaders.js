import { safeRequest } from '../http.js';

const HEADERS = Object.freeze([
  ['content-security-policy',   'Content-Security-Policy'],
  ['permissions-policy',        'Permissions-Policy'],
  ['referrer-policy',           'Referrer-Policy'],
  ['strict-transport-security', 'Strict-Transport-Security'],
  ['x-content-type-options',    'X-Content-Type-Options'],
  ['x-frame-options',           'X-Frame-Options'],
]);

const MAX_VALUE_LENGTH = 500; // header values come from the scanned site: keep them bounded

/**
 * Checks which HTTP security headers the page sends. Tries HEAD first and falls
 * back to GET (headers only) for servers that reject HEAD. A network failure
 * throws: reporting every header as missing would be a false verdict.
 */
export async function checkSecurityHeaders(url, { timeoutMs }) {
  let res = await safeRequest(url, { method: 'HEAD', timeoutMs });
  if (res.status === 405 || res.status === 501) {
    res = await safeRequest(url, { method: 'GET', timeoutMs });
  }

  const rules = HEADERS.map(([id, title]) => {
    const raw = res.headers[id];
    const present = raw !== undefined;
    return {
      id,
      title,
      present,
      value: present ? String(raw).slice(0, MAX_VALUE_LENGTH) : null,
      status: present ? 'passed' : 'failed',
    };
  });

  const passed = rules.filter(r => r.present).length;
  return {
    scores: { passed, failed: rules.length - passed, total: rules.length, percent: Math.round((passed / rules.length) * 100) },
    rules,
  };
}
