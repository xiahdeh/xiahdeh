import { BlockList, isIP } from 'node:net';
import { lookup as dnsLookupCb } from 'node:dns';
import { lookup as dnsLookup } from 'node:dns/promises';

// Non-public ranges. NAT64 and 6to4 are blocked as a whole because they can smuggle
// a private IPv4 inside an IPv6 literal. IPv4-mapped (::ffff:0:0/96) is handled in
// isPublicIp: as a BlockList rule it would also match every plain IPv4 address.
const blocked = new BlockList();
for (const [net, prefix] of [
  ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16],
  ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.88.99.0', 24], ['192.168.0.0', 16],
  ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
]) blocked.addSubnet(net, prefix, 'ipv4');
for (const [net, prefix] of [
  ['::', 128], ['::1', 128], ['64:ff9b::', 96], ['100::', 64], ['2001::', 23],
  ['2001:db8::', 32], ['2002::', 16], ['fc00::', 7], ['fe80::', 10], ['ff00::', 8],
]) blocked.addSubnet(net, prefix, 'ipv6');

const bare = host => host.replace(/^\[|\]$/g, '');

export function isPublicIp(address) {
  const family = isIP(address);
  if (family === 0) return false;
  if (family === 4) return !blocked.check(address, 'ipv4');
  // WHATWG URL normalises every spelling (::ffff:1.2.3.4, 0:0:0:0:0:ffff:…) to "::ffff:…".
  const normalised = new URL(`http://[${address}]/`).hostname.slice(1, -1);
  return !normalised.startsWith('::ffff:') && !blocked.check(address, 'ipv6');
}

/** Checks the parts of a URL that need no DNS: scheme, port, credentials, literal hosts. */
export function isSafeUrlShape(u) {
  if (u.protocol !== 'http:' && u.protocol !== 'https:') return false;
  if (u.port !== '' || u.username || u.password) return false; // default ports only
  const host = bare(u.hostname).toLowerCase();
  if (!host || host === 'localhost' || host.endsWith('.localhost')) return false;
  return isIP(host) === 0 || isPublicIp(host);
}

/**
 * Normalises user input into a scannable URL: adds https:// when no scheme was
 * typed, drops the fragment, rejects anything that is not a plain public-looking
 * http(s) URL on a default port. Returns a URL or null. No DNS here.
 */
export function parseScanUrl(raw) {
  if (typeof raw !== 'string') return null;
  const text = raw.trim();
  if (!text || text.length > 2048 || /[\s\u0000-\u001f]/.test(text)) return null;
  try {
    const u = new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(text) ? text : `https://${text}`);
    u.hash = '';
    return isSafeUrlShape(u) ? u : null;
  } catch {
    return null;
  }
}

/** True when every address the hostname resolves to is public (DNS check). */
export async function resolvesToPublic(hostname) {
  const host = bare(hostname);
  if (isIP(host)) return isPublicIp(host);
  try {
    const addresses = await dnsLookup(host, { all: true });
    return addresses.length > 0 && addresses.every(a => isPublicIp(a.address));
  } catch {
    return false;
  }
}

/**
 * `lookup` option for http(s).request: validates the address at connection time,
 * so a hostname cannot pass the pre-check and then rebind to a private IP.
 */
export function publicLookup(hostname, options, callback) {
  const opts = typeof options === 'object' && options !== null ? options : { family: options };
  dnsLookupCb(hostname, { family: opts.family ?? 0, hints: opts.hints, all: true }, (err, addresses) => {
    if (err) return callback(err);
    if (!addresses.length || !addresses.every(a => isPublicIp(a.address))) {
      return callback(new Error('Adresse non publique bloquée'));
    }
    return opts.all ? callback(null, addresses) : callback(null, addresses[0].address, addresses[0].family);
  });
}
