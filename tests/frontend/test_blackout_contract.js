// Run: node tests/frontend/test_blackout_contract.js
// Contract parsing of the Blackout frontend (no DOM needed): payload validation, defaults, enabled:false, garbage, i18n coverage.
'use strict';
const assert = require('assert');
const fs = require('fs'), path = require('path');
const ROOT = path.resolve(__dirname, '..', '..');
global.window = global;
global.document = { getElementById: () => null, documentElement: { lang: 'it' } };
require(path.join(ROOT, 'js/cb-i18n.js'));
require(path.join(ROOT, 'js/cb-i18n-060.js'));
require(path.join(ROOT, 'js/cb-blackout.js'));
const P = window.CBBlackout._pure;
let n = 0;
function t(name, fn) { try { fn(); n++; console.log('ok   ' + name); } catch (e) { console.error('FAIL ' + name + '\n' + (e.stack || e)); process.exitCode = 1; } }

t('people: sorted by exposure, clamped, ids stringified', () => {
  const r = P.parsePeople({ enabled: true, people: [{ id: 'b', name: 'B', docs: 3, exclusive: 1, exposure: 40, topics: 2 }, { id: 7, name: 'A', docs: 9, exclusive: 5, exposure: 140.4, topics: 3 }], totals: { docs: 12, people: 2 }, truncated: true });
  assert.strictEqual(r.enabled, true);
  assert.deepStrictEqual(r.people.map(p => p.id), ['7', 'b']);
  assert.strictEqual(r.people[0].exposure, 100);
  assert.strictEqual(r.truncated, true);
  assert.deepStrictEqual(r.totals, { docs: 12, people: 2 });
});
t('people: entries without id or name are dropped', () => {
  const r = P.parsePeople({ enabled: true, people: [{ name: 'x' }, { id: 1 }, null, 5, { id: 2, name: 'ok', exposure: 3 }] });
  assert.strictEqual(r.people.length, 1);
  assert.strictEqual(r.people[0].name, 'ok');
});
t('people: 0 people is a valid, empty result', () => {
  const r = P.parsePeople({ enabled: true, people: [], totals: { docs: 0, people: 0 }, truncated: false });
  assert.strictEqual(r.enabled, true); assert.strictEqual(r.people.length, 0);
});
t('people: enabled:false switches the feature off', () => {
  const r = P.parsePeople({ enabled: false });
  assert.strictEqual(r.enabled, false); assert.deepStrictEqual(r.people, []);
});
t('people: garbage throws (shown as an error, not as an empty list)', () => {
  [null, undefined, 'x', 3, []].forEach(g => assert.throws(() => P.parsePeople(g)));
});
const full = {
  enabled: true, person: { id: 'anna', name: 'Anna Conti' },
  summary: { docsAffected: 489, topicsOrphaned: 2, topicsThin: 1, deadlines: 3, decisions: 4, shareOfCompany: 0.326, severity: 'critical' },
  orphaned: [{ topic: 'Alpha', docs: 130, lastTouched: 1790000000, files: [{ id: 5, name: 'a.docx', path: '/x/a.docx' }, { nope: 1 }, null] }],
  thin: [{ topic: 'Vendite', docs: 7, others: [{ id: 'm', name: 'Marco' }] }],
  deadlines: [{ title: 'Rinnovo', date: '2027-01-15', file: { id: 5, name: 'a.docx', path: '/x' } }],
  decisions: [{ text: 'Deciso X', date: '2026-10-02', file: { id: 6, name: 'b.docx', path: '/y' } }],
  successors: [{ id: 'm', name: 'Marco', covers: 4, share: 0.65 }, { id: 'z', name: 'Zed', covers: 1, share: 40 }],
  galaxy: { lost: [1, 2, '3', 'x'], weakened: [9] }, handoverAvailable: true,
};
t('simulate: full payload round-trips', () => {
  const r = P.parseSimulate(JSON.parse(JSON.stringify(full)));
  assert.strictEqual(r.person.name, 'Anna Conti');
  assert.strictEqual(r.summary.severity, 'critical');
  assert.strictEqual(r.summary.shareOfCompany, 0.326);
  assert.strictEqual(r.orphaned[0].files.length, 1);          // entries without a positive id, and null, are dropped
  assert.deepStrictEqual(r.galaxy.lost, [1, 2, 3]);             // numeric strings accepted, junk dropped
  assert.strictEqual(r.handoverAvailable, true);
  assert.strictEqual(r.successors[1].share, 0.4);              // 40 (percent) normalised to 0.4
});
t('simulate: missing sections default to empty lists and zeros', () => {
  const r = P.parseSimulate({ enabled: true, person: { id: 1, name: 'X' } });
  ['orphaned', 'thin', 'deadlines', 'decisions', 'successors'].forEach(k => assert.deepStrictEqual(r[k], []));
  assert.deepStrictEqual(r.galaxy, { lost: [], weakened: [] });
  assert.strictEqual(r.summary.docsAffected, 0); assert.strictEqual(r.summary.severity, 'low');
  assert.strictEqual(r.handoverAvailable, false);
});
t('simulate: unknown severity is derived from the share; share is clamped to 0..1', () => {
  assert.strictEqual(P.parseSimulate({ enabled: true, summary: { shareOfCompany: 0.2, severity: 'weird' } }).summary.severity, 'high');
  assert.strictEqual(P.parseSimulate({ enabled: true, summary: { shareOfCompany: 7 } }).summary.shareOfCompany, 1);
  assert.strictEqual(P.parseSimulate({ enabled: true, summary: { shareOfCompany: -1 } }).summary.shareOfCompany, 0);
  assert.strictEqual(P.severityOf(0.01), 'low'); assert.strictEqual(P.severityOf(0.05), 'medium'); assert.strictEqual(P.severityOf(0.15), 'high'); assert.strictEqual(P.severityOf(0.3), 'critical');
});
t('simulate: enabled:false and garbage', () => {
  assert.strictEqual(P.parseSimulate({ enabled: false }).enabled, false);
  [null, 'x', [], 4].forEach(g => assert.throws(() => P.parseSimulate(g)));
});
t('simulate: HTML in names stays plain text data (the view only uses textContent)', () => {
  const r = P.parseSimulate({ enabled: true, person: { id: 1, name: '<img src=x onerror=alert(1)>' } });
  assert.strictEqual(r.person.name, '<img src=x onerror=alert(1)>');
  const src = fs.readFileSync(path.join(ROOT, 'js/cb-blackout.js'), 'utf8');
  const bad = src.split('\n').filter(l => /innerHTML|html:/.test(l) && !/ICON\.|ICON\[|rsvg|<svg viewBox/.test(l));
  assert.deepStrictEqual(bad, [], 'only static SVG may be injected as html');
});
t('easeOut is monotonic on 0..1 and clamped', () => {
  let prev = -1; for (let i = 0; i <= 20; i++) { const v = P.easeOut(i / 20); assert.ok(v >= prev); prev = v; }
  assert.strictEqual(P.easeOut(-3), 0); assert.strictEqual(P.easeOut(9), 1);
});
t('layout is O(n), deterministic and independent of the subset', () => {
  const g = { nodes: [[10, 'a', 0, 0, 1, 0, [], ''], [11, 'b', 1, 0, 1, 1, [], '']], clusters: [{ name: 'A', n: 1 }, { name: 'B', n: 1 }], owners: ['x', 'y'] };
  const a = P.place(g), b = P.place({ nodes: [g.nodes[1]], clusters: g.clusters, owners: g.owners });
  assert.deepStrictEqual(a.P[1], b.P[0]);
});
t('synthetic galaxy stays within the cap', () => {
  const people = Array.from({ length: 30 }, (_, i) => ({ id: 'p' + i, name: 'P' + i, docs: 5000 }));
  const g = P.synthGalaxy(people, 1500); assert.ok(g.nodes.length <= 1500 && g.nodes.length > 10);
});
t('i18n: every bo_/tab_blackout key exists in de, en and it, with the same {placeholders}', () => {
  const D = window.CBI.dict, keys = Object.keys(D.it).filter(k => /^(bo_|tab_blackout)/.test(k));
  assert.ok(keys.length > 40);
  const ph = s => (String(s).match(/\{\w+\}/g) || []).sort().join();
  keys.forEach(k => ['de', 'en'].forEach(l => { assert.ok(D[l][k], l + ' misses ' + k); assert.strictEqual(ph(D[l][k]), ph(D.it[k]), 'placeholders differ for ' + k + ' in ' + l); }));
  ['de', 'en'].forEach(l => Object.keys(D[l]).filter(k => /^bo_/.test(k)).forEach(k => assert.ok(D.it[k], 'it misses ' + k)));
});
t('tone: no blame words in the user-facing strings', () => {
  const bad = /\b(colpa|schuld|fault|blame|worst|peggior|ranking|classifica|schlechtest)\b/i;
  const D = window.CBI.dict; ['it', 'de', 'en'].forEach(l => Object.keys(D[l]).filter(k => /^bo_/.test(k)).forEach(k => assert.ok(!bad.test(D[l][k]), l + '.' + k)));
});
console.log(n + ' passed' + (process.exitCode ? ' (with failures)' : ''));
