// Run: node tests/frontend/test_storyline.js
// Storyline frontend without a DOM: asOf twin of the PHP function, density, events, i18n coverage.
'use strict';
const assert = require('assert');
const fs = require('fs'), path = require('path');
const ROOT = path.resolve(__dirname, '..', '..');
global.window = global;
global.document = { getElementById: () => null, documentElement: { lang: 'it' } };
for (const f of ['cb-i18n', 'cb-i18n-060', 'cb-i18n-080', 'cb-storyline']) require(path.join(ROOT, 'js/' + f + '.js'));
const P = window.CBStoryline._pure;
let n = 0;
function t(name, fn) { try { fn(); n++; console.log('ok   ' + name); } catch (e) { console.error('FAIL ' + name + '\n' + (e.stack || e)); process.exitCode = 1; } }

t('asOf gives the same answers as PHP', () => {
  const f = JSON.parse(fs.readFileSync(path.join(ROOT, 'tests/fixtures/storyline-asof.json'), 'utf8'));
  assert.ok(f.cases.length >= 6);
  f.cases.forEach(c => assert.deepStrictEqual(P.asOf(f.story, c.day), c.expect, c.day));
});
t('day numbers survive year ends, leap days and clock changes', () => {
  ['2024-02-29', '2025-12-31', '2026-01-01', '2025-03-30', '2025-10-26'].forEach(d => assert.strictEqual(P.iso(P.num(d)), d));
  assert.strictEqual(P.num('2026-01-01') - P.num('2025-12-31'), 1);
});
t('density: nothing without documents, highest where they are', () => {
  assert.strictEqual(P.density([], 100, 10), 0);
  assert.ok(P.density([100, 101, 300], 100, 10) > P.density([100, 101, 300], 300, 10));
});
t('events are unique and sorted', () => {
  assert.deepStrictEqual(P.events({ docs: [{ day: '2025-01-02' }, { day: '2025-01-01' }], decisions: [{ day: '2025-01-02' }], threads: [], singles: [] }).map(P.iso), ['2025-01-01', '2025-01-02']);
});
t('i18n: same keys and placeholders in it/de/en, every used key exists', () => {
  const D = window.CBI.dict, keys = l => Object.keys(D[l]).filter(k => /^sl_|storyline|^tour_11/.test(k)).sort();
  assert.deepStrictEqual(keys('it'), keys('de')); assert.deepStrictEqual(keys('it'), keys('en'));
  const ph = s => (s.match(/\{\w+\}/g) || []).sort().join();
  keys('en').forEach(k => { assert.strictEqual(ph(D.it[k]), ph(D.en[k]), k); assert.strictEqual(ph(D.de[k]), ph(D.en[k]), k); });
  const src = fs.readFileSync(path.join(ROOT, 'js/cb-storyline.js'), 'utf8');
  const used = new Set((src.match(/'sl_[a-z0-9_]+'/g) || []).map(s => s.slice(1, -1)));
  for (const k of used) if (!k.endsWith('_')) assert.ok(D.en[k] || D.en[k + '1'], 'missing ' + k);
  const all = src + fs.readFileSync(path.join(ROOT, 'js/cb-app.js'), 'utf8');
  keys('en').filter(k => /^sl_/.test(k)).forEach(k => assert.ok(used.has(k) || used.has(k.replace(/1$/, '')) || /^sl_(u|p|f|src)_/.test(k) || /^sl_(film|asof)$/.test(k) || all.includes("'" + k + "'"), 'unused ' + k));
});
t('no HTML sinks', () => { assert.ok(!/innerHTML|insertAdjacentHTML|outerHTML|html:/.test(fs.readFileSync(path.join(ROOT, 'js/cb-storyline.js'), 'utf8'))); });
console.log(n + ' tests');
