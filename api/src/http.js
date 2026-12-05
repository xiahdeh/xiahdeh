import http from 'node:http';
import https from 'node:https';
import zlib from 'node:zlib';
import { isSafeUrlShape, publicLookup } from './urlGuard.js';

const REDIRECT_STATUS = new Set([301, 302, 303, 307, 308]);
const USER_AGENT = 'XiahdehScan/2 (+https://www.xiahdeh.com)';
const DECODERS = { gzip: zlib.createGunzip, 'x-gzip': zlib.createGunzip, deflate: zlib.createInflate, br: zlib.createBrotliDecompress };

function requestOnce(url, { method, headers, maxBytes, readBody, decode, timeoutMs }) {
  return new Promise((resolve, reject) => {
    const client = url.protocol === 'https:' ? https : http;
    const req = client.request(url, {
      method,
      headers: { 'user-agent': USER_AGENT, accept: '*/*', ...(decode && { 'accept-encoding': 'gzip, deflate, br' }), ...headers },
      lookup: publicLookup,
      signal: AbortSignal.timeout(timeoutMs),
    }, res => {
      if (!readBody) {
        res.destroy();
        return resolve({ status: res.statusCode, headers: res.headers, body: null, truncated: false });
      }
      // The size cap applies to the decoded bytes: a small compressed answer can inflate enormously.
      const makeDecoder = decode && DECODERS[String(res.headers['content-encoding'] || '').toLowerCase()];
      const stream = makeDecoder ? res.pipe(makeDecoder()) : res;
      res.on('error', reject);
      const chunks = [];
      let size = 0;
      stream.on('data', chunk => {
        size += chunk.length;
        if (size > maxBytes) {
          res.destroy();
          stream.destroy();
          return resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks), truncated: true });
        }
        chunks.push(chunk);
      });
      stream.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks), truncated: false }));
      stream.on('error', reject);
    });
    req.on('error', reject);
    req.end();
  });
}

/**
 * SSRF-safe request to a URL influenced by the scanned site: every hop (initial
 * URL and each redirect) must be a public http(s) URL on a default port, the
 * resolved IP is re-checked at connection time, the body is size-capped and the
 * whole call is bounded in time. `decode` asks for (and decompresses) gzip, deflate or brotli.
 * Returns { status, headers, body, truncated, url, redirects }.
 */
export async function safeRequest(rawUrl, {
  method = 'GET', headers = {}, readBody = false, decode = false,
  maxBytes = 2 * 1024 * 1024, timeoutMs = 10_000, maxRedirects = 5,
} = {}) {
  let url = new URL(rawUrl);
  for (let hop = 0; ; hop++) {
    if (!isSafeUrlShape(url)) throw new Error(`URL non autorisée : ${url.hostname}`);
    const result = await requestOnce(url, { method, headers, maxBytes, readBody, decode, timeoutMs });
    const location = result.headers.location;
    if (!REDIRECT_STATUS.has(result.status) || !location) return { ...result, url: url.href, redirects: hop };
    if (hop >= maxRedirects) throw new Error('Trop de redirections');
    url = new URL(location, url);
  }
}
