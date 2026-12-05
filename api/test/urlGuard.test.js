import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isPublicIp, parseScanUrl, resolvesToPublic } from '../src/urlGuard.js';

test('isPublicIp refuse les plages privées, réservées et les IPv6 déguisées', () => {
  for (const ip of ['127.0.0.1', '10.1.2.3', '172.16.0.1', '172.31.255.255', '192.168.1.1', '169.254.169.254',
    '100.64.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255', '::1', '::', 'fe80::1', 'fd00::1', 'fc00::1',
    '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::1', '2001:db8::1', 'not-an-ip']) {
    assert.equal(isPublicIp(ip), false, ip);
  }
  for (const ip of ['8.8.8.8', '93.184.216.34', '172.32.0.1', '2606:4700:4700::1111']) {
    assert.equal(isPublicIp(ip), true, ip);
  }
});

test('parseScanUrl normalise une saisie utilisateur', () => {
  assert.equal(parseScanUrl('example.com')?.href, 'https://example.com/');
  assert.equal(parseScanUrl('  http://example.com/a?b=1#frag ')?.href, 'http://example.com/a?b=1');
  assert.equal(parseScanUrl('https://www.xiahdeh.com:443/')?.href, 'https://www.xiahdeh.com/');
});

test('parseScanUrl rejette les cibles dangereuses ou invalides', () => {
  for (const bad of ['', '   ', 'file:///etc/passwd', 'ftp://example.com', 'javascript:alert(1)',
    'http://localhost/', 'http://app.localhost/', 'http://127.0.0.1/', 'http://2130706433/', 'http://0x7f.1/',
    'http://[::1]/', 'http://[::ffff:127.0.0.1]/', 'http://169.254.169.254/latest/meta-data',
    'https://example.com:8443/', 'https://user:pass@example.com/', 'https://exa mple.com', 'https://example.com/\nX: 1',
    `https://example.com/${'a'.repeat(2100)}`, null, undefined, 42]) {
    assert.equal(parseScanUrl(bad), null, String(bad).slice(0, 40));
  }
});

test('resolvesToPublic traite les IP littérales sans DNS', async () => {
  assert.equal(await resolvesToPublic('8.8.8.8'), true);
  assert.equal(await resolvesToPublic('10.0.0.1'), false);
  assert.equal(await resolvesToPublic('[::1]'), false);
});
