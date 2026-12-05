// Builds the rule texts the site shows in its detail panels from the wording of the first version (BACKUP/api-v1/languages).
// Run from the repository root when that wording changes:  node site/bin/build-catalog.mjs
// The texts are HTML written by the Opquast / GreenIT authors: only p, ul, ol, li, em, strong and code survive, without attributes,
// so the site can print them as they are.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const out = join(root, 'site', 'modules', 'Scans', 'resources', 'catalog');
mkdirSync(out, { recursive: true });

const ALLOWED = 'p|ul|ol|li|em|strong|code';
const tidy = html => String(html ?? '')
  .replace(new RegExp(`<(/?)(${ALLOWED})\\b[^>]*>`, 'gi'), '\u0001$1$2\u0002') // keep the allowed tags, without attributes
  .replace(/</g, '&lt;').replace(/>/g, '&gt;')                                   // everything else becomes text
  .replace(/\u0001(\/?)([a-z]+)\u0002/g, (_, slash, tag) => `<${slash}${tag.toLowerCase()}>`)
  .replace(/\s*\n\s*/g, ' ')
  .trim();
const text = value => String(value ?? '').replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
const write = (name, data) => writeFileSync(join(out, name), `${JSON.stringify(data)}\n`);

for (const locale of ['fr', 'en']) {
  const v1 = JSON.parse(readFileSync(join(root, 'BACKUP', 'api-v1', 'languages', `${locale}.json`), 'utf8'));

  write(`opquast.details.${locale}.json`, Object.fromEntries(Object.entries(v1.opquast.details).map(([id, d]) => [id, {
    objectives: tidy(d.objectives), solutions: tidy(d.solutions), controls: tidy(d.controls), url: String(d.url ?? ''), tags: String(d.tags ?? ''),
  }])));

  write(`greenit.details.${locale}.json`, Object.fromEntries(Object.entries(v1.greenit.details).map(([id, d]) => [id, {
    description: tidy(d.description), techniques: tidy(d.techniques), validation: tidy(d.validation),
    impact: text(d.impact), difficulty: text(d.difficulty), priority: text(d.priority), url: String(d.url ?? ''),
  }])));

  write(`axe.${locale}.json`, {
    rules: Object.fromEntries(Object.entries(v1.axe?.rules ?? {}).map(([id, title]) => [id, text(title)])),
    descriptions: Object.fromEntries(Object.entries(v1.axe?.descriptions ?? {}).map(([id, d]) => [id, text(d)])),
  });

  write(`headers.${locale}.json`, Object.fromEntries(Object.entries(v1.securityheaders?.rules ?? {}).map(([id, d]) => [id, text(d)])));
}
// Which sub-pillars each rule votes for: the engine's own catalogues, so the site can say how many rules a sub-pillar has.
const { ALL_RULES: GREENIT } = await import('../../api/src/tools/greenitRules.js');
const { ALL_RULES: OPQUAST } = await import('../../api/src/tools/opquastRules.js');
write('greenit.subpillars.fr.json', Object.fromEntries(GREENIT.map(r => [r.id, r['sub-pillars']])));
write('opquast.subpillars.fr.json', Object.fromEntries(OPQUAST.map(r => [r.id, r['sub-pillars']])));
console.log('Catalogue écrit dans', out);
