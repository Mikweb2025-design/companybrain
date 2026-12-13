/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Blackout: knowledge-loss ("bus factor") simulator. Dependency-free canvas scene + result panel.
 * API (all under /apps/companybrain): GET /api/blackout/people, GET /api/blackout/simulate?person=<id>.
 * It describes knowledge exposure, never the worth of a person. Nothing is stored in the browser.
 */
(function (root) {
  'use strict';

  var PAL = [38, 200, 12, 140, 262, 48, 172, 340]; // same restrained palette as the galaxy (hue values)
  var SEV = ['low', 'medium', 'high', 'critical'];
  var T_BLACKOUT = 6.8, T_ORPHAN = 5.0, T_WEAK = 5.3, T_RESCUE = 3.6, FAR = 1e9;

  // ---------- pure helpers (also used by tests/frontend) ----------
  function num(v, d) { v = typeof v === 'string' && v.trim() !== '' ? +v : v; return typeof v === 'number' && isFinite(v) ? v : (d === undefined ? 0 : d); }
  function clamp(v, a, b) { return v < a ? a : v > b ? b : v; }
  function str(v) { return typeof v === 'string' ? v : (typeof v === 'number' ? String(v) : ''); }
  function arr(v) { return Array.isArray(v) ? v : []; }
  function easeOut(x) { x = clamp(x, 0, 1); return 1 - Math.pow(1 - x, 3); }
  function fileOf(f) {
    if (!f || typeof f !== 'object') return null;
    var id = num(f.id, 0);
    if (!(id > 0)) return null;
    return { id: id, name: str(f.name) || ('#' + id), path: str(f.path) };
  }
  function severityOf(share) { return share >= 0.3 ? 'critical' : share >= 0.15 ? 'high' : share >= 0.05 ? 'medium' : 'low'; }

  /** Validates the /people payload. Throws on garbage; returns {enabled:false} when the admin switched the feature off. */
  function parsePeople(j) {
    if (!j || typeof j !== 'object' || Array.isArray(j)) throw new Error('bad payload');
    if (j.enabled === false) return { enabled: false, people: [], totals: { docs: 0, people: 0 }, truncated: false };
    var people = arr(j.people).filter(function (p) { return p && typeof p === 'object' && p.id != null && str(p.name) !== ''; }).map(function (p) {
      return { id: String(p.id), name: str(p.name), docs: Math.max(0, num(p.docs)), exclusive: Math.max(0, num(p.exclusive)), exposure: clamp(Math.round(num(p.exposure)), 0, 100), topics: Math.max(0, num(p.topics)) };
    }).sort(function (a, b) { return b.exposure - a.exposure; });
    var t = j.totals && typeof j.totals === 'object' ? j.totals : {};
    return { enabled: true, people: people, totals: { docs: Math.max(0, num(t.docs)), people: Math.max(0, num(t.people, people.length)) }, truncated: !!j.truncated };
  }

  /** Validates the /simulate payload into a fully-populated object (every list exists, numbers are clamped). */
  function parseSimulate(j) {
    if (!j || typeof j !== 'object' || Array.isArray(j)) throw new Error('bad payload');
    if (j.enabled === false) return { enabled: false };
    var p = j.person && typeof j.person === 'object' ? j.person : {}, s = j.summary && typeof j.summary === 'object' ? j.summary : {};
    var share = clamp(num(s.shareOfCompany), 0, 1), g = j.galaxy && typeof j.galaxy === 'object' ? j.galaxy : {};
    var ids = function (a) { return arr(a).map(function (x) { return num(x, NaN); }).filter(function (x) { return !isNaN(x); }); };
    return {
      enabled: true,
      person: { id: String(p.id == null ? '' : p.id), name: str(p.name) },
      summary: { docsAffected: Math.max(0, num(s.docsAffected)), topicsOrphaned: Math.max(0, num(s.topicsOrphaned)), topicsThin: Math.max(0, num(s.topicsThin)), deadlines: Math.max(0, num(s.deadlines)), decisions: Math.max(0, num(s.decisions)), shareOfCompany: share, severity: SEV.indexOf(s.severity) >= 0 ? s.severity : severityOf(share) },
      orphaned: arr(j.orphaned).filter(function (o) { return o && typeof o === 'object'; }).map(function (o) { return { topic: str(o.topic), docs: Math.max(0, num(o.docs)), lastTouched: o.lastTouched == null ? null : o.lastTouched, files: arr(o.files).map(fileOf).filter(Boolean) }; }),
      thin: arr(j.thin).filter(function (o) { return o && typeof o === 'object'; }).map(function (o) { return { topic: str(o.topic), docs: Math.max(0, num(o.docs)), others: arr(o.others).filter(function (x) { return x && typeof x === 'object'; }).map(function (x) { return { id: String(x.id == null ? '' : x.id), name: str(x.name) }; }) }; }),
      deadlines: arr(j.deadlines).filter(function (o) { return o && typeof o === 'object'; }).map(function (o) { return { title: str(o.title), date: str(o.date), file: fileOf(o.file) }; }),
      decisions: arr(j.decisions).filter(function (o) { return o && typeof o === 'object'; }).map(function (o) { return { text: str(o.text), date: str(o.date), file: fileOf(o.file) }; }),
      successors: arr(j.successors).filter(function (o) { return o && typeof o === 'object' && str(o.name) !== ''; }).map(function (o) { var sh = num(o.share); return { id: String(o.id == null ? '' : o.id), name: str(o.name), covers: Math.max(0, num(o.covers)), share: clamp(sh > 1 ? sh / 100 : sh, 0, 1) }; }),
      galaxy: { lost: ids(g.lost), weakened: ids(g.weakened) },
      handoverAvailable: j.handoverAvailable === true,
    };
  }

  function rng(seed) {
    var a = (seed * 2654435761) >>> 0;
    return function () { a |= 0; a = (a + 0x6D2B79F5) | 0; var t = Math.imul(a ^ (a >>> 15), 1 | a); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
  }
  function norm(s) { return String(s || '').trim().toLowerCase(); }

  /** Positions: cluster centres on a spiral (as in the galaxy), documents in an id-seeded cloud around theirs. O(n), no pairwise pass. */
  function place(data) {
    var K = data.clusters.length, C = [], order = data.clusters.map(function (c, i) { return i; }).sort(function (a, b) { return num(data.clusters[b].n) - num(data.clusters[a].n); });
    order.forEach(function (idx, rank) {
      var ang = rank * 2.39996, rad = rank === 0 ? 0 : 62 + 52 * Math.sqrt(rank);
      C[idx] = { x: Math.cos(ang) * rad, y: Math.sin(rank * 1.7) * 22, z: Math.sin(ang) * rad, r: 11 + 7 * Math.cbrt(Math.max(1, num(data.clusters[idx].n))), rank: rank, hue: PAL[rank % PAL.length] };
    });
    if (!K) C[0] = { x: 0, y: 0, z: 0, r: 40, rank: 0, hue: PAL[0] };
    var P = data.nodes.map(function (n) {
      var r = rng(num(n[0]) + 1), u = r() * 2 - 1, th = r() * 6.2832, s = Math.sqrt(1 - u * u), c = C[n[2]] || C[0], rr = c.r * Math.cbrt(r());
      return { x: c.x + s * Math.cos(th) * rr, y: c.y + u * rr * 0.8, z: c.z + s * Math.sin(th) * rr };
    });
    return { C: C, P: P };
  }

  /** Stand-in constellation when the galaxy is unavailable: one cloud per person, stars proportional to their documents. */
  function synthGalaxy(people, cap) {
    var tot = people.reduce(function (a, p) { return a + Math.max(1, p.docs); }, 0) || 1, nodes = [], k = 1;
    var ps = people.slice(0, 12);
    ps.forEach(function (p, oi) {
      var c = Math.max(3, Math.round(Math.max(1, p.docs) / tot * Math.min(cap, 600)));
      for (var i = 0; i < c; i++) nodes.push([-(k++), '', oi % 6, 0, 1000, oi, [], '']);
    });
    var cl = []; for (var q = 0; q < 6; q++) cl.push({ name: '', n: nodes.length / 6 });
    return { nodes: nodes, edges: [], clusters: cl, owners: ps.map(function (p) { return p.name; }), now: 0, synthetic: true };
  }

  // ---------- sprites ----------
  var KINDS = { red: [2, 78, 52], amber: [38, 95, 60], green: [140, 62, 58], ember: [215, 10, 50] };
  function sprite(h, s, l) {
    var z = 64, c = document.createElement('canvas'); c.width = c.height = z;
    var g = c.getContext('2d'), gr = g.createRadialGradient(z / 2, z / 2, 0, z / 2, z / 2, z / 2);
    gr.addColorStop(0, 'hsla(' + h + ',' + s + '%,92%,1)'); gr.addColorStop(0.16, 'hsla(' + h + ',' + s + '%,' + Math.max(l, 66) + '%,1)'); gr.addColorStop(0.3, 'hsla(' + h + ',' + s + '%,' + l + '%,.28)'); gr.addColorStop(1, 'hsla(' + h + ',' + s + '%,' + l + '%,0)');
    g.fillStyle = gr; g.fillRect(0, 0, z, z); return c;
  }

  // ---------- the scene ----------
  function createScene(canvas, opt) {
    opt = opt || {};
    var ctx = canvas.getContext('2d'), simple = !!opt.simple, cap = opt.cap || 1500, dpr = simple ? 1 : Math.min(2, root.devicePixelRatio || 1);
    var W = 0, H = 0, cam = { yaw: 0.6, pitch: 0.38, dist: 300, tx: 0, ty: 0, tz: 0 };
    var data = null, lay = null, S = null, T = 0, mode = 'idle', raf = 0, last = 0, alive = true, reduced = !!opt.reduced, preview = -1;
    var orphan = [], anchors = [], lines = [], fx = { cost: 0, frames: 0, worst: 0 };
    var spr = {}; if (!simple) { PAL.forEach(function (h, i) { spr['h' + i] = sprite(h, 70, 60); }); Object.keys(KINDS).forEach(function (k) { spr[k] = sprite(KINDS[k][0], KINDS[k][1], KINDS[k][2]); }); }
    var far = []; for (var f = 0; f < (simple ? 0 : 110); f++) { var r = rng(f + 7); far.push([r() * 6.283, (r() - 0.5) * 2, r() * 0.7 + 0.3]); }

    function resize() {
      var r = canvas.getBoundingClientRect(); W = Math.max(160, r.width); H = Math.max(160, r.height);
      canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr); ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      if (!running()) drawFrame(0);
    }
    function running() { return raf !== 0; }

    function sample(a, k) { if (a.length <= k) return a; var o = []; for (var j = 0; j < k; j++) o.push(a[Math.floor(j * a.length / k)]); return o; }
    function pickIdx(must) {
      var n = data.nodes.length, mset = {}, m = [], o = [], i;
      must.forEach(function (id) { mset[id] = 1; });
      for (i = 0; i < n; i++) (mset[data.nodes[i][0]] ? m : o).push(i);
      m = sample(m, Math.floor(cap * 0.6));
      return m.concat(sample(o, cap - m.length));
    }
    function build(must) {
      var idx = pickIdx(must), n = idx.length, ownerHue = {};
      S = { n: n, idx: idx, x: new Float32Array(n), y: new Float32Array(n), z: new Float32Array(n), cl: new Int16Array(n), own: new Int16Array(n), id: new Array(n), kind: new Array(n), sz: new Float32Array(n),
        tOff: new Float32Array(n).fill(FAR), tRel: new Float32Array(n).fill(FAR), weak: new Uint8Array(n), sx: new Float32Array(n), sy: new Float32Array(n), sk: new Float32Array(n), zz: new Float32Array(n) };
      for (var i = 0; i < n; i++) {
        var nd = data.nodes[idx[i]], p = lay.P[idx[i]];
        S.x[i] = p.x; S.y[i] = p.y; S.z[i] = p.z; S.cl[i] = nd[2]; S.own[i] = nd[5] == null ? -1 : nd[5]; S.id[i] = nd[0];
        S.kind[i] = S.own[i] >= 0 ? 'h' + (S.own[i] % PAL.length) : 'h' + ((lay.C[nd[2]] || lay.C[0]).rank % PAL.length);
        S.sz[i] = 4.6 + Math.min(5, Math.log10(Math.max(10, num(nd[4], 1000))) * 0.9);
      }
      var cx = 0, cy = 0, cz = 0; for (i = 0; i < n; i++) { cx += S.x[i]; cy += S.y[i]; cz += S.z[i]; }
      if (n) { cam.tx = cx / n; cam.ty = cy / n; cam.tz = cz / n; }
      var d = []; for (i = 0; i < n; i++) d.push(Math.hypot(S.x[i] - cam.tx, S.y[i] - cam.ty, S.z[i] - cam.tz)); d.sort(function (a, b) { return a - b; });
      cam.dist = Math.max(120, (d.length ? d[Math.floor(d.length * 0.92)] : 100) * 2.15);
    }

    function setData(g, people) {
      data = g; lay = place(g); orphan = []; anchors = []; lines = []; mode = 'idle'; T = 0; build([]);
      draw1();
    }

    /** Loads the result: marks lost/weak stars, plans the waves, the orphan constellations and the rescue lines. */
    function load(res) {
      var lost = {}, weak = {}; res.galaxy.lost.forEach(function (id) { lost[id] = 1; }); res.galaxy.weakened.forEach(function (id) { weak[id] = 1; });
      build(res.galaxy.lost.concat(res.galaxy.weakened));
      var n = S.n, i, L = [], ox = 0, oy = 0, oz = 0;
      for (i = 0; i < n; i++) if (lost[S.id[i]]) { L.push(i); ox += S.x[i]; oy += S.y[i]; oz += S.z[i]; } else if (weak[S.id[i]]) S.weak[i] = 1;
      var m = L.length; if (m) { ox /= m; oy /= m; oz /= m; }
      var rr = rng(m + 3);
      L.sort(function (a, b) { return Math.hypot(S.x[a] - ox, S.y[a] - oy, S.z[a] - oz) - Math.hypot(S.x[b] - ox, S.y[b] - oy, S.z[b] - oz); });
      L.forEach(function (i, k) { var w = (k / Math.max(1, m)) * 3, q = Math.floor(w); S.tOff[i] = 0.55 + q * 1.5 + (w - q) * 1.15 + rr() * 0.3; });
      // orphan constellations: those whose documents are (almost) all dark, counted on the full node list
      var tot = {}, lo = {}; data.nodes.forEach(function (nd) { tot[nd[2]] = (tot[nd[2]] || 0) + 1; if (lost[nd[0]]) lo[nd[2]] = (lo[nd[2]] || 0) + 1; });
      orphan = []; Object.keys(lo).forEach(function (c) { if (lo[c] / tot[c] >= 0.7) orphan[c] = true; });
      // rescue: successors re-light up to Σshare of the dark stars, grouped by constellation
      anchors = []; lines = [];
      var sc = res.successors.slice(0, 3), total = sc.reduce(function (a, s) { return a + s.share; }, 0), need = Math.round(Math.min(1, total) * m);
      if (sc.length && need > 0) {
        var byC = {}; L.forEach(function (i) { (byC[S.cl[i]] = byC[S.cl[i]] || []).push(i); });
        var cl = Object.keys(byC).sort(function (a, b) { return byC[b].length - byC[a].length; }), groups = sc.map(function () { return []; }), used = sc.map(function () { return 0; }), got = 0;
        cl.forEach(function (c) {
          if (got >= need) return;
          var best = 0; sc.forEach(function (s, k) { if (used[k] / Math.max(0.01, s.share) < used[best] / Math.max(0.01, sc[best].share)) best = k; });
          var take = byC[c].slice(0, need - got); groups[best] = groups[best].concat(take); used[best] += take.length; got += take.length;
        });
        sc.forEach(function (s, k) {
          var g = groups[k], ax = 0, ay = 0, az = 0, c = 0, nm = norm(s.name), j;
          for (j = 0; j < n; j++) if (!S.tOff[j] || S.tOff[j] >= FAR) if (S.own[j] >= 0 && norm(data.owners[S.own[j]]) === nm) { ax += S.x[j]; ay += S.y[j]; az += S.z[j]; c++; }
          if (!c) for (j = 0; j < n; j++) if (S.tOff[j] >= FAR) { ax += S.x[j]; ay += S.y[j]; az += S.z[j]; c++; }
          anchors[k] = c ? { x: ax / c, y: ay / c, z: az / c } : { x: cam.tx, y: cam.ty, z: cam.tz };
          g.forEach(function (i, q) { S.tRel[i] = T_BLACKOUT + 0.5 + (T_RESCUE - 1.3) * (q / Math.max(1, g.length)); lines.push([i, k]); });
        });
      }
    }

    function proj(i, cyw, syw, cp, sp, f) {
      var x = S.x[i] - cam.tx, y = S.y[i] - cam.ty, z = S.z[i] - cam.tz;
      var x1 = x * cyw - z * syw, z1 = x * syw + z * cyw, y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp + cam.dist, k = f / Math.max(20, z2);
      S.sx[i] = W / 2 + x1 * k; S.sy[i] = H / 2 + y1 * k; S.sk[i] = k; S.zz[i] = z2;
    }
    function pt(p, cyw, syw, cp, sp, f) {
      var x = p.x - cam.tx, y = p.y - cam.ty, z = p.z - cam.tz, x1 = x * cyw - z * syw, z1 = x * syw + z * cyw, y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp + cam.dist, k = f / Math.max(20, z2);
      return { x: W / 2 + x1 * k, y: H / 2 + y1 * k, z: z2 };
    }

    function drawFrame(ts) {
      var t0 = performance.now();
      ctx.clearRect(0, 0, W, H);
      if (!S) return;
      var cyw = Math.cos(cam.yaw), syw = Math.sin(cam.yaw), cp = Math.cos(cam.pitch), sp = Math.sin(cam.pitch), f = Math.min(W, H) * (simple ? 1.05 : 0.95), i, n = S.n;
      // far dust
      if (far.length) { ctx.fillStyle = '#fff'; for (i = 0; i < far.length; i++) { var a = far[i][0] + cam.yaw * far[i][2] * 0.4; ctx.globalAlpha = 0.12 + 0.2 * far[i][2] * (0.65 + 0.35 * Math.sin(ts * 1.1 + i)); ctx.fillRect(((Math.cos(a) * 0.5 + 0.5) * W * 1.1) - W * 0.05, (far[i][1] * 0.5 + 0.5 + cam.pitch * 0.15) * H, 1.2 * far[i][2], 1.2 * far[i][2]); } }
      var boost = n < 400 ? 1.6 : 1;
      for (i = 0; i < n; i++) proj(i, cyw, syw, cp, sp, f);
      // rescue lines: they restart from the dark points and run to the successor
      if (lines.length && T > T_BLACKOUT) {
        ctx.globalCompositeOperation = 'lighter'; ctx.lineWidth = 1.1;
        var stride = Math.max(1, Math.ceil(lines.length / 70)), ap = anchors.map(function (p) { return pt(p, cyw, syw, cp, sp, f); });
        for (var q = 0; q < lines.length; q += stride) {
          var li = lines[q][0], tr = S.tRel[li], p = clamp((T - (tr - 0.7)) / 0.7, 0, 1), fade = 1 - clamp((T - tr) / 0.6, 0, 1);
          if (p <= 0 || fade <= 0) continue;
          var an = ap[lines[q][1]], hx = S.sx[li] + (an.x - S.sx[li]) * p, hy = S.sy[li] + (an.y - S.sy[li]) * p;
          ctx.strokeStyle = 'rgba(110,231,150,' + (0.55 * fade).toFixed(3) + ')'; ctx.beginPath(); ctx.moveTo(S.sx[li], S.sy[li]); ctx.lineTo(hx, hy); ctx.stroke();
        }
        ap.forEach(function (a2, k) { var pulse = 0.55 + 0.35 * Math.sin(T * 5 + k); ctx.globalAlpha = pulse; ctx.strokeStyle = 'rgba(110,231,150,.9)'; ctx.beginPath(); ctx.arc(a2.x, a2.y, 7 + 2 * Math.sin(T * 4 + k), 0, 6.283); ctx.stroke(); });
        ctx.globalAlpha = 1;
      }
      ctx.globalCompositeOperation = 'lighter';
      for (i = 0; i < n; i++) {
        if (S.zz[i] < 10) continue;
        var kind = S.kind[i], al, tOff = S.tOff[i], sz = S.sz[i] * S.sk[i] * 0.55 * boost, depth = Math.min(1, 520 / S.zz[i]), tw = 0.8 + 0.2 * Math.sin(ts * 1.3 + i * 1.7);
        if (tOff < FAR) {
          if (T < tOff - 0.8) al = 0.72 * tw;
          else if (T < tOff) { al = Math.sin(T * 19 + i * 12.9) > 0.15 ? 0.78 : 0.08; }
          else if (S.tRel[i] < FAR && T >= S.tRel[i]) { kind = 'green'; al = 0.9 * clamp((T - S.tRel[i]) / 0.5, 0, 1); sz *= 1 + 0.5 * Math.max(0, 1 - (T - S.tRel[i]) / 0.5); }
          else if (orphan[S.cl[i]] && T >= T_ORPHAN) { kind = 'red'; al = clamp((T - T_ORPHAN) / 0.8, 0, 1) * (0.34 + 0.08 * Math.sin(ts * 1.6 + i)); }
          else { kind = 'ember'; al = 0.16; }
        } else if (S.weak[i] && T >= T_WEAK) { kind = 'amber'; al = clamp((T - T_WEAK) / 0.6, 0, 1) * (0.55 + 0.35 * Math.sin(ts * 4.2 + i * 0.9)) + (1 - clamp((T - T_WEAK) / 0.6, 0, 1)) * 0.72 * tw; sz *= 1.15; }
        else al = 0.72 * tw;
        if (preview >= 0 && mode === 'idle') { if (S.own[i] === preview) sz *= 1.6; else al *= 0.35; }
        al *= depth; if (al <= 0.005) continue;
        ctx.globalAlpha = al > 1 ? 1 : al;
        if (simple) { ctx.fillStyle = kind.charAt(0) === 'h' ? 'hsl(' + PAL[+kind.slice(1)] + ',70%,68%)' : 'hsl(' + KINDS[kind][0] + ',' + KINDS[kind][1] + '%,' + (KINDS[kind][2] + 8) + '%)'; var s2 = Math.max(1.4, sz * 0.7); ctx.fillRect(S.sx[i] - s2, S.sy[i] - s2, s2 * 2, s2 * 2); }
        else { var s3 = Math.max(2.4, sz * 1.05); ctx.drawImage(spr[kind], S.sx[i] - s3, S.sy[i] - s3, s3 * 2, s3 * 2); }
      }
      ctx.globalCompositeOperation = 'source-over'; ctx.globalAlpha = 1;
      // constellation names (largest first), red once orphaned
      if (!simple && data.clusters.length && W > 560) {
        ctx.font = '600 11px ui-sans-serif, system-ui, sans-serif'; ctx.textAlign = 'center';
        var ord = data.clusters.map(function (c, k) { return k; }).sort(function (a, b) { return num(data.clusters[b].n) - num(data.clusters[a].n); }).slice(0, 9);
        ord.forEach(function (k) {
          var c = lay.C[k]; if (!c || !data.clusters[k].name) return; var q2 = pt({ x: c.x, y: c.y - c.r * 0.95 - 6, z: c.z }, cyw, syw, cp, sp, f); if (q2.z < 10) return;
          var dead = orphan[k] && T >= T_ORPHAN; ctx.globalAlpha = Math.min(0.85, 430 / q2.z) * (dead ? 1 : 0.8); ctx.fillStyle = dead ? '#ff8a80' : 'hsl(' + c.hue + ',55%,80%)'; ctx.fillText(String(data.clusters[k].name).toUpperCase(), q2.x, q2.y);
        });
        ctx.globalAlpha = 1;
      }
      var dt = performance.now() - t0; fx.cost += dt; fx.frames++; if (dt > fx.worst) fx.worst = dt;
    }

    function loop(ts) {
      if (!alive) return;
      if (!canvas.isConnected) { destroy(); return; }
      var s = ts / 1000, dt = Math.min(0.05, s - last || 0.016); last = s;
      if (mode === 'run') { T += dt; if (opt.onFrame) opt.onFrame(T); if (T >= T_BLACKOUT + T_RESCUE + 0.3) { mode = 'done'; if (opt.onFrame) opt.onFrame(T); } }
      cam.yaw += dt * (mode === 'run' ? 0.03 : 0.06);
      drawFrame(s); raf = requestAnimationFrame(loop);
    }
    function start() { if (reduced || raf || !alive) return; last = 0; raf = requestAnimationFrame(loop); }
    function stopLoop() { if (raf) cancelAnimationFrame(raf); raf = 0; }
    function draw1() { if (!raf) drawFrame(T); }
    function destroy() { alive = false; stopLoop(); if (ro) ro.disconnect(); else root.removeEventListener('resize', resize); }

    var ro = root.ResizeObserver ? new root.ResizeObserver(resize) : null; if (ro) ro.observe(canvas); else root.addEventListener('resize', resize);
    resize();

    return {
      setData: setData, destroy: destroy, resize: resize, start: start,
      setReduced: function (v) { reduced = !!v; if (reduced) stopLoop(); else start(); },
      preview: function (name) {
        preview = -1; if (data && name) data.owners.forEach(function (o, i) { if (norm(o) === norm(name)) preview = i; });
        draw1(); return preview >= 0;
      },
      /** Plays the full sequence (blackout, then rescue). */
      play: function (res) { load(res); T = 0; mode = 'run'; preview = -1; if (reduced) { this.finish(); } else start(); },
      /** Jumps to the end state (also the static reduced-motion version). */
      finish: function () { if (mode === 'idle' && !S) return; if (mode === 'idle') mode = 'run'; T = T_BLACKOUT + T_RESCUE + 1; mode = 'done'; if (opt.onFrame) opt.onFrame(T); draw1(); },
      reset: function () { if (!data) return; mode = 'idle'; T = 0; orphan = []; anchors = []; lines = []; build([]); draw1(); },
      load: load,
      mode: function () { return mode; },
      time: function () { return T; },
      count: function () { return S ? S.n : 0; },
      stats: function () { return { frames: fx.frames, avgMs: fx.frames ? fx.cost / fx.frames : 0, worstMs: fx.worst, stars: S ? S.n : 0 }; },
      ownerOf: function (name) { var r = -1; if (data) data.owners.forEach(function (o, i) { if (norm(o) === norm(name)) r = i; }); return r; },
      ownerHue: function (name) { var r = this.ownerOf(name); return r >= 0 ? PAL[r % PAL.length] : null; },
    };
  }

  // ---------- the view ----------
  var cache = { people: null, at: 0 };

  function probe(X, force) {
    if (!force && cache.people && Date.now() - cache.at < 60000) return cache.people;
    var p = X.api('GET', '/api/blackout/people').then(parsePeople);
    cache.people = p; cache.at = Date.now();
    p.catch(function () { if (cache.people === p) cache.people = null; });
    return p;
  }

  var ICON = {
    lock: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
    play: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l12-7.5z"/></svg>',
    stop: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>',
    redo: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>',
  };
  function iconEl(X, k) { return X.h('span', { class: 'cb-bo-ico', html: ICON[k] }); }

  function reducedMotion() { try { return !!(root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { return false; } }
  function isPhone() { try { return !!(root.matchMedia && root.matchMedia('(max-width: 560px)').matches); } catch (e) { return false; } }

  function view(el, X) {
    var h = X.h, t = X.t, clear = X.clear, LANG = root.CBI.lang, nf;
    try { nf = new Intl.NumberFormat(LANG); } catch (e) { nf = { format: function (v) { return String(v); } }; }
    var st = { people: null, sel: 0, phase: 'idle', res: null, scene: null, token: 0, galaxy: null, synth: false, ro: null, handoverDone: false };
    var section = h('section', { class: 'cb-bo', 'data-phase': 'idle' });
    el.appendChild(section);
    section.appendChild(X.loader());

    function showError(retry) {
      clear(section); section.setAttribute('data-phase', 'error');
      section.appendChild(h('div', { class: 'cb-card cb-empty cb-bo-msg', role: 'alert' }, [h('p', { text: t('err') }), h('button', { class: 'cb-btn small', type: 'button', text: t('bo_retry'), onclick: retry })]));
    }
    function boot(force) {
      clear(section); section.appendChild(X.loader());
      var gal = X.S && X.S.galData ? Promise.resolve(X.S.galData) : X.api('GET', '/api/galaxy').then(function (g) { if (X.S) X.S.galData = g; return g; }).catch(function () { return null; });
      Promise.all([probe(X, force), gal]).then(function (r) {
        if (!section.isConnected) return;
        if (!r[0].enabled) { if (X.onDisabled) X.onDisabled(); return; }
        st.people = r[0]; st.galaxy = r[1] && r[1].nodes && r[1].nodes.length && r[1].clusters ? r[1] : null;
        build();
      }).catch(function () { if (section.isConnected) showError(function () { boot(true); }); });
    }

    // ----- construction -----
    var canvas, sub, hud, counters = {}, ringArc, ringTxt, ringLbl, peopleBox, chips = [], btnGo, btnStop, btnAgain, srBox, panel, errBox;
    function build() {
      clear(section);
      var P = st.people.people;
      if (!P.length) { section.setAttribute('data-phase', 'empty'); section.appendChild(h('div', { class: 'cb-card cb-empty cb-bo-msg' }, [h('p', { text: t('bo_empty') })])); return; }
      canvas = h('canvas', { class: 'cb-bo-canvas', role: 'img', 'aria-label': t('bo_scene') });
      sub = h('p', { class: 'cb-bo-sub', text: t('bo_sub') });
      var head = h('div', { class: 'cb-bo-row' }, [h('div', {}, [h('h2', { text: t('bo_title') }), sub]), h('p', { class: 'cb-bo-priv' }, [h('span', { class: 'cb-bo-ico', html: ICON.lock }), h('span', { text: t('bo_priv') })])]);
      var defs = [['docs', 'bo_c_docs'], ['orph', 'bo_c_orph'], ['dl', 'bo_c_dl'], ['dec', 'bo_c_dec']];
      var C = 2 * Math.PI * 26;
      ringArc = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
      [['cx', '30'], ['cy', '30'], ['r', '26'], ['class', 'cb-bo-arc'], ['stroke-dasharray', C.toFixed(2) + ' ' + C.toFixed(2)], ['stroke-dashoffset', C.toFixed(2)]].forEach(function (a) { ringArc.setAttribute(a[0], a[1]); });
      ringTxt = h('span', { class: 'cb-bo-pct', text: '0%' }); ringLbl = h('b', { text: '' });
      var ring = h('div', { class: 'cb-bo-ring' }, [h('span', { class: 'cb-bo-rsvg', html: '<svg viewBox="0 0 60 60" width="64" height="64" aria-hidden="true"><circle cx="30" cy="30" r="26" class="cb-bo-track"/></svg>' }), ringTxt, h('div', { class: 'cb-bo-rlab' }, [h('small', { text: t('bo_sev') }), ringLbl])]);
      ring.firstChild.firstChild.appendChild(ringArc);
      hud = h('div', { class: 'cb-bo-hud', 'aria-hidden': 'true' }, defs.map(function (d) {
        var b = h('b', { text: '0' }); counters[d[0]] = b; return h('div', { class: 'cb-bo-c' }, [b, h('span', { text: t(d[1]) })]);
      }).concat([ring]));
      btnGo = h('button', { class: 'cb-btn cb-bo-go', type: 'button', onclick: run }, [iconEl(X, 'play'), h('span', { text: t('bo_simulate') })]);
      btnStop = h('button', { class: 'cb-btn ghost cb-bo-stop', type: 'button', onclick: stop }, [iconEl(X, 'stop'), h('span', { text: t('bo_stop') })]);
      btnAgain = h('button', { class: 'cb-btn ghost cb-bo-again', type: 'button', onclick: replay }, [iconEl(X, 'redo'), h('span', { text: t('bo_replay') })]);
      errBox = h('p', { class: 'cb-bo-err', role: 'alert' });
      var bar = h('div', { class: 'cb-bo-bar' }, [btnGo, btnStop, btnAgain, h('button', { class: 'cb-btn ghost cb-bo-reset', type: 'button', text: t('bo_reset'), onclick: reset }), h('span', { class: 'cb-bo-keys', text: t('bo_hint') }), errBox]);
      peopleBox = h('div', { class: 'cb-bo-people', role: 'radiogroup', 'aria-label': t('bo_people') });
      P.slice(0, 40).forEach(function (p, i) {
        var C2 = 2 * Math.PI * 23, off = C2 * (1 - p.exposure / 100);
        var chip = h('button', { class: 'cb-bo-p', type: 'button', role: 'radio', 'aria-checked': i === 0 ? 'true' : 'false', tabindex: i === 0 ? '0' : '-1', 'data-i': String(i),
          'aria-label': p.name + ', ' + t('bo_exposure', { n: p.exposure }) + ', ' + t('bo_docs_n', { n: nf.format(p.docs) }), onclick: function () { choose(i, false); }, onfocus: function () { /* roving */ } }, [
          h('span', { class: 'cb-bo-av' }, [h('span', { class: 'cb-bo-rsvg2', html: '<svg viewBox="0 0 52 52" width="52" height="52" aria-hidden="true"><circle cx="26" cy="26" r="23" class="cb-bo-track"/><circle cx="26" cy="26" r="23" class="cb-bo-arc2" stroke-dasharray="' + C2.toFixed(2) + ' ' + C2.toFixed(2) + '" stroke-dashoffset="' + off.toFixed(2) + '"/></svg>' }), X.avatar(p.name, p.id)]),
          h('span', { class: 'cb-bo-pn' }, [h('b', { text: p.name }), h('small', { text: p.exposure + '% · ' + t('bo_docs_n', { n: nf.format(p.docs) }) })]),
        ]);
        chips.push(chip); peopleBox.appendChild(chip);
      });
      peopleBox.addEventListener('keydown', onKeys);
      var legend = h('ul', { class: 'cb-bo-legend', 'aria-hidden': 'true' }, [['lit', 'bo_legend_lit'], ['lost', 'bo_legend_lost'], ['orph', 'bo_legend_orph'], ['frag', 'bo_legend_frag'], ['rec', 'bo_legend_rec']].map(function (x) { return h('li', {}, [h('i', { class: 'lg-' + x[0] }), t(x[1])]); }));
      var scene = h('div', { class: 'cb-bo-scene' }, [canvas, h('div', { class: 'cb-bo-top' }, [head, hud]), h('div', { class: 'cb-bo-bottom' }, [bar, peopleBox, st.people.truncated ? h('p', { class: 'cb-bo-trunc', text: t('bo_trunc') }) : null, legend])]);
      panel = h('aside', { class: 'cb-bo-result', 'aria-label': t('bo_title') });
      srBox = h('div', { class: 'cb-bo-sr', role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true' });
      section.appendChild(scene); section.appendChild(panel); section.appendChild(srBox);
      section.setAttribute('data-phase', 'idle');

      var phone = isPhone();
      st.scene = createScene(canvas, { simple: phone, cap: phone ? 500 : 1500, reduced: reducedMotion(), onFrame: onFrame });
      st.synth = !st.galaxy;
      st.gdata = st.galaxy || synthGalaxy(P, phone ? 500 : 1500);
      st.scene.setData(st.gdata, P);
      st.scene.start();
      choose(0, true);
      document.addEventListener('keydown', onDocKey);
    }

    function cur() { return st.people.people[st.sel]; }
    function choose(i, silent) {
      i = clamp(i, 0, chips.length - 1);
      if (st.phase === 'run') return;
      if (st.phase === 'result' && i !== st.sel) { clearResult(); st.scene.reset(); }
      st.sel = i;
      chips.forEach(function (c, k) { c.setAttribute('aria-checked', k === i ? 'true' : 'false'); c.tabIndex = k === i ? 0 : -1; c.classList.toggle('on', k === i); });
      var p = cur(); sub.textContent = t('bo_sub_pick', { name: p.name });
      if (st.phase === 'idle') st.scene.preview(p.name);
      try { chips[i].scrollIntoView({ block: 'nearest', inline: 'center' }); } catch (e) { /* old browsers */ }
      if (!silent) chips[i].focus();
    }
    function onKeys(e) {
      var k = e.key, i = st.sel;
      if (k === 'ArrowRight' || k === 'ArrowDown') i++; else if (k === 'ArrowLeft' || k === 'ArrowUp') i--; else if (k === 'Home') i = 0; else if (k === 'End') i = chips.length - 1;
      else if (k === 'Enter') { e.preventDefault(); run(); return; } else return;
      e.preventDefault(); choose(i, false);
    }
    function onDocKey(e) {
      if (!section.isConnected) { document.removeEventListener('keydown', onDocKey); return; }
      if (e.key !== 'Escape' || e.defaultPrevented) return;
      if (document.querySelector('#cb-root .cb-tour')) return;
      if (st.phase === 'run') { e.preventDefault(); stop(); }
      else if (st.phase === 'result') { e.preventDefault(); reset(); }
    }

    // ----- phases -----
    function setPhase(p) { st.phase = p; section.setAttribute('data-phase', p); }
    function setCounters(k) {
      var s = st.res.summary;
      counters.docs.textContent = nf.format(Math.round(s.docsAffected * k)); counters.orph.textContent = nf.format(Math.round(s.topicsOrphaned * k));
      counters.dl.textContent = nf.format(Math.round(s.deadlines * k)); counters.dec.textContent = nf.format(Math.round(s.decisions * k));
    }
    function setRing(k) {
      var s = st.res.summary, C = 2 * Math.PI * 26;
      ringArc.setAttribute('stroke-dashoffset', (C * (1 - clamp(Math.sqrt(s.shareOfCompany) * k, 0, 1))).toFixed(2));
      ringTxt.textContent = Math.round(s.shareOfCompany * 100 * k) + '%';
    }
    function onFrame(T) {
      if (st.phase !== 'run' && st.phase !== 'result') return;
      if (st.phase === 'run') {
        setCounters(easeOut((T - 0.3) / 5.6)); setRing(easeOut((T - 5.0) / 1.7));
        if (T >= T_BLACKOUT) enterResult();
      }
    }
    function sevClass() { return st.res.summary.severity; }
    function run() {
      if (st.phase === 'run' || !st.people) return;
      errBox.textContent = '';
      var p = cur(), tok = ++st.token;
      btnGo.disabled = true; btnGo.setAttribute('aria-busy', 'true');
      X.api('GET', '/api/blackout/simulate?person=' + encodeURIComponent(p.id)).then(parseSimulate).then(function (res) {
        if (tok !== st.token || !section.isConnected) return;
        btnGo.disabled = false; btnGo.removeAttribute('aria-busy');
        if (!res.enabled) { if (X.onDisabled) X.onDisabled(); return; }
        if (!res.person.name) res.person.name = p.name;
        if (st.synth) res.galaxy = synthResult();
        st.res = res; clearResult(); play();
      }).catch(function () { if (tok !== st.token) return; btnGo.disabled = false; btnGo.removeAttribute('aria-busy'); errBox.textContent = t('err'); });
    }
    /** Only when the real galaxy is missing: the person's own stand-in stars go dark, every sixth other one is weakened. */
    function synthResult() {
      var g = { lost: [], weakened: [] };
      st.gdata.nodes.forEach(function (nd, k) { if (nd[5] === st.sel) g.lost.push(nd[0]); else if (k % 6 === 0) g.weakened.push(nd[0]); });
      if (!g.lost.length) st.gdata.nodes.forEach(function (nd, k) { if (k % 25 === 0) g.lost.push(nd[0]); });
      return g;
    }
    function play() {
      var res = st.res, sev = sevClass();
      section.setAttribute('data-sev', sev);
      ringLbl.textContent = t('bo_sev_' + sev); setCounters(0); setRing(0);
      st.scene.setReduced(reducedMotion());
      setPhase('run'); sub.textContent = t('bo_running');
      if (reducedMotion()) { setCounters(1); setRing(1); st.scene.play(res); st.scene.finish(); enterResult(true); return; }
      st.scene.play(res);
    }
    function stop() { if (st.phase !== 'run') return; st.scene.finish(); setCounters(1); setRing(1); enterResult(); }
    function replay() { if (!st.res || st.phase === 'run') return; clearResult(); st.scene.reset(); play(); }
    function reset() {
      st.token++; clearResult(); st.scene.reset(); setPhase('idle'); section.removeAttribute('data-sev'); btnGo.disabled = false; btnGo.removeAttribute('aria-busy');
      choose(st.sel, true); st.scene.preview(cur().name); try { chips[st.sel].focus(); } catch (e) { /* ignore */ }
    }
    function clearResult() { clear(panel); panel.classList.remove('on', 'cb-bo-fade'); if (st.phase === 'result') { setPhase('idle'); } srBox.textContent = ''; }
    function enterResult(still) {
      if (st.phase === 'result') return;
      setPhase('result'); setCounters(1); setRing(1);
      renderResult(st.res); sub.textContent = t('bo_sub_done', { name: st.res.person.name });
      panel.classList.add('on'); setTimeout(function () { panel.classList.add('cb-bo-fade'); }, 40);
      srBox.textContent = describe(st.res);
      try { btnAgain.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
    }

    function describe(res) {
      var s = res.summary;
      return t('bo_sr', { name: res.person.name, sev: t('bo_sev_' + s.severity), docs: nf.format(s.docsAffected), orph: s.topicsOrphaned, thin: s.topicsThin, dl: s.deadlines, dec: s.decisions, succ: res.successors.length ? res.successors.map(function (x) { return x.name; }).join(', ') : t('bo_sr_none') });
    }

    // ----- result panel -----
    function fmtDate(v) {
      if (v == null || v === '') return '';
      if (typeof v === 'number' || /^\d{9,11}$/.test(String(v))) return X.dateTs(+v);
      if (/^\d{4}-\d{2}-\d{2}/.test(String(v))) return X.dateIso(String(v).slice(0, 10));
      return String(v);
    }
    function link(f, label) {
      if (!f) return null;
      var href = root.OC && root.OC.generateUrl ? root.OC.generateUrl('/f/' + f.id) : '/index.php/f/' + f.id;
      return h('a', { class: 'cb-link', href: href, target: '_blank', rel: 'noopener', title: f.path || f.name, text: label || f.name });
    }
    function sect(title, sub2, rows, cls) {
      var s = h('section', { class: 'cb-bo-sec ' + (cls || '') }, [h('h3', { text: title }), sub2 ? h('p', { class: 'cb-soft', text: sub2 }) : null]);
      if (!rows.length) s.appendChild(h('p', { class: 'cb-soft cb-bo-none', text: t('bo_none') }));
      rows.forEach(function (r) { s.appendChild(r); });
      return s;
    }
    function renderResult(res) {
      clear(panel);
      var s = res.summary, share = Math.round(s.shareOfCompany * 100);
      panel.appendChild(h('div', { class: 'cb-bo-head', 'data-sev': s.severity }, [
        h('span', { class: 'cb-bo-badge', text: t('bo_sev_' + s.severity) }),
        h('h3', { text: res.person.name }),
        h('p', { class: 'cb-bo-sum', text: t('bo_sum_' + s.severity, { name: res.person.name, share: share }) }),
        h('p', { class: 'cb-soft cb-bo-est', text: t('bo_note_est') }),
      ]));
      panel.appendChild(sect(t('bo_orph_h'), t('bo_orph_s'), res.orphaned.map(function (o) {
        var fl = o.files.slice(0, 4).map(function (f) { return h('li', {}, [link(f)]); }), more = o.files.length - 4;
        var meta = t('bo_docs_aff', { n: nf.format(o.docs) }) + (o.lastTouched ? ' · ' + t('bo_updated', { d: fmtDate(o.lastTouched) }) : '');
        return h('div', { class: 'cb-bo-item orph' }, [h('strong', { text: o.topic }), h('small', { class: 'cb-soft', text: meta }), h('ul', { class: 'cb-bo-files' }, fl.concat(more > 0 ? [h('li', { class: 'cb-soft', text: t('bo_more', { n: more }) })] : []))]);
      }), 'orph'));
      if (res.thin.length) panel.appendChild(sect(t('bo_thin_h'), '', res.thin.map(function (o) {
        var names = o.others.map(function (x) { return x.name; }).filter(Boolean).join(', ');
        return h('div', { class: 'cb-bo-item thin' }, [h('strong', { text: o.topic }), h('small', { class: 'cb-soft', text: t('bo_docs_aff', { n: nf.format(o.docs) }) + (names ? ' · ' + t('bo_thin_with', { names: names }) : '') })]);
      }), 'thin'));
      panel.appendChild(sect(t('bo_dl_h'), '', res.deadlines.map(function (d) { return h('div', { class: 'cb-bo-item' }, [h('time', { text: fmtDate(d.date) }), h('strong', { text: d.title }), link(d.file)]); })));
      panel.appendChild(sect(t('bo_dec_h'), '', res.decisions.map(function (d) { return h('div', { class: 'cb-bo-item' }, [h('time', { text: fmtDate(d.date) }), h('p', { text: d.text }), link(d.file)]); })));
      panel.appendChild(sect(t('bo_succ_h'), '', res.successors.map(function (u) {
        return h('div', { class: 'cb-bo-succ' }, [X.avatar(u.name, u.id), h('div', {}, [h('strong', { text: u.name }), h('small', { class: 'cb-soft', text: t('bo_covers', { n: nf.format(u.covers) }) + ' · ' + t('bo_share', { n: Math.round(u.share * 100) }) }), h('span', { class: 'cb-bo-meter' }, [h('i', { style: 'width:' + Math.round(u.share * 100) + '%' })])])]);
      }), 'succ'));
      var acts = h('div', { class: 'cb-bo-acts' }), saved = h('p', { class: 'cb-bo-saved', role: 'status' });
      if (res.handoverAvailable) acts.appendChild(h('button', { class: 'cb-btn', type: 'button', onclick: function (e) { handover(res, e.currentTarget, saved); } }, [h('span', { text: t('bo_ho') })]));
      if (root.CBChat && root.CBChat.ask && !(root.CBI.cfg && root.CBI.cfg.chat === false)) {
        var an = (root.CBI.cfg && root.CBI.cfg.assistant_name) || 'Neural Assist';
        acts.appendChild(h('button', { class: 'cb-btn ghost', type: 'button', text: t('bo_ask', { a: an }), onclick: function () { root.CBChat.ask(t('bo_ask_q', { name: res.person.name })); } }));
      }
      panel.appendChild(acts); panel.appendChild(saved);
      panel.scrollTop = 0;
    }
    function handover(res, btn, out) {
      btn.disabled = true; clear(out);
      X.api('POST', '/api/handover', { lang: LANG, to: res.successors[0] ? res.successors[0].name : '', note: t('bo_ho_note', { name: res.person.name }) }).then(function (s) {
        btn.disabled = false; out.appendChild(h('span', { class: 'cb-ok' }, [t('bo_ho_saved', { p: s.path || '' }) + ' ', s.url ? h('a', { class: 'cb-link', href: s.url, target: '_blank', rel: 'noopener', text: t('bo_open') }) : null]));
      }).catch(function () { btn.disabled = false; out.textContent = t('err'); });
    }

    boot(false);
    return { destroy: function () { if (st.scene) st.scene.destroy(); document.removeEventListener('keydown', onDocKey); }, scene: function () { return st.scene; }, state: st };
  }

  root.CBBlackout = { view: view, probe: probe, createScene: createScene, _pure: { parsePeople: parsePeople, parseSimulate: parseSimulate, severityOf: severityOf, easeOut: easeOut, synthGalaxy: synthGalaxy, place: place }, TIMING: { blackout: T_BLACKOUT, rescue: T_RESCUE } };
})(typeof window !== 'undefined' ? window : globalThis);
