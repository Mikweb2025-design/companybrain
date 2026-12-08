/* SPDX-License-Identifier: AGPL-3.0-or-later
 * The Company Brain galaxy: a small dependency-free 3D renderer on a 2D canvas.
 * node = [fileId, name, cluster, mtime, size, ownerIdx, labels[], ext]; edge = [a, b, weight]
 */
(function (root) {
  'use strict';

  function rng(seed) {
    var a = (seed * 2654435761) >>> 0;
    return function () {
      a |= 0; a = (a + 0x6D2B79F5) | 0;
      var t = Math.imul(a ^ (a >>> 15), 1 | a);
      t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }

  /** Positions: clusters on a spiral arm, documents in a cloud around their cluster, light edges pull related documents together. */
  function layout(data) {
    var K = data.clusters.length, C = [], i;
    var order = data.clusters.map(function (c, idx) { return idx; }).sort(function (a, b) { return data.clusters[b].n - data.clusters[a].n; });
    order.forEach(function (idx, rank) {
      var ang = rank * 2.39996, rad = rank === 0 ? 0 : 62 + 52 * Math.sqrt(rank);
      C[idx] = { x: Math.cos(ang) * rad, y: Math.sin(rank * 1.7) * 22, z: Math.sin(ang) * rad, r: 11 + 7 * Math.cbrt(data.clusters[idx].n), hue: PAL[rank % PAL.length] };
    });
    var P = data.nodes.map(function (n) {
      var r = rng(n[0]), u = r() * 2 - 1, th = r() * Math.PI * 2, s = Math.sqrt(1 - u * u), c = C[n[2]], rr = c.r * Math.cbrt(r());
      return { x: c.x + s * Math.cos(th) * rr, y: c.y + u * rr * 0.8, z: c.z + s * Math.sin(th) * rr };
    });
    for (var it = 0; it < 30; it++) {
      data.edges.forEach(function (e) {
        var a = P[e[0]], b = P[e[1]], k = (data.nodes[e[0]][2] === data.nodes[e[1]][2] ? 0.012 * Math.min(3, e[2]) : 0.0006);
        var dx = b.x - a.x, dy = b.y - a.y, dz = b.z - a.z;
        a.x += dx * k; a.y += dy * k; a.z += dz * k; b.x -= dx * k; b.y -= dy * k; b.z -= dz * k;
      });
      for (i = 0; i < P.length; i++) {
        var n = data.nodes[i], c = C[n[2]], p = P[i];
        p.x += (c.x - p.x) * 0.02; p.y += (c.y - p.y) * 0.02; p.z += (c.z - p.z) * 0.02;
        for (var j = i + 1; j < P.length; j++) {
          if (data.nodes[j][2] !== n[2]) continue;
          var q = P[j], dx = q.x - p.x, dy = q.y - p.y, dz = q.z - p.z, d2 = dx * dx + dy * dy + dz * dz;
          if (d2 < 64 && d2 > 0.0001) { var f = (8 - Math.sqrt(d2)) * 0.05 / Math.sqrt(d2); p.x -= dx * f; p.y -= dy * f; p.z -= dz * f; q.x += dx * f; q.y += dy * f; q.z += dz * f; }
        }
      }
    }
    return { C: C, P: P };
  }

  // restrained palette (hue values): amber, sky, coral, sage, lilac, sand, teal, rose
  var PAL = [38, 200, 12, 140, 262, 48, 172, 340];

  function sprite(hue) {
    var s = 64, c = document.createElement('canvas'); c.width = c.height = s;
    var g = c.getContext('2d'), gr = g.createRadialGradient(s / 2, s / 2, 0, s / 2, s / 2, s / 2);
    gr.addColorStop(0, 'hsla(' + hue + ',70%,92%,1)'); gr.addColorStop(0.16, 'hsla(' + hue + ',72%,72%,1)'); gr.addColorStop(0.3, 'hsla(' + hue + ',70%,60%,.28)'); gr.addColorStop(1, 'hsla(' + hue + ',70%,55%,0)');
    g.fillStyle = gr; g.fillRect(0, 0, s, s);
    return c;
  }

  function create(canvas, data, opts) {
    opts = opts || {};
    var ctx = canvas.getContext('2d'), L = layout(data), W = 0, H = 0, dpr = Math.min(2, root.devicePixelRatio || 1);
    var cam = { yaw: 0.6, pitch: 0.35, dist: 330, tx: 0, ty: 0, tz: 0 }, goal = null, hl = null, hover = -1, running = true, last = 0, idleSince = 0, t0 = performance.now();
    var sprites = L.C.map(function (c) { return sprite(c.hue); });
    var stars = []; for (var s = 0; s < 220; s++) { var r = rng(s + 7); stars.push([r() * 6.283, (r() - 0.5) * 2, r() * 0.7 + 0.3]); }
    var proj = data.nodes.map(function () { return { x: 0, y: 0, z: 0, s: 0 }; });
    var centroid = L.P.reduce(function (a, p) { a.x += p.x; a.y += p.y; a.z += p.z; return a; }, { x: 0, y: 0, z: 0 });
    if (L.P.length) { cam.tx = centroid.x / L.P.length; cam.ty = centroid.y / L.P.length; cam.tz = centroid.z / L.P.length; }
    var dists = L.P.map(function (p) { return Math.hypot(p.x - cam.tx, p.y - cam.ty, p.z - cam.tz); }).sort(function (x, y) { return x - y; });
    var maxR = dists.length ? dists[Math.floor(dists.length * 0.9)] : 100; cam.dist = Math.max(120, maxR * 1.9);
    var now = data.now || Date.now() / 1000;

    function resize() {
      var r = canvas.getBoundingClientRect(); W = Math.max(200, r.width); H = Math.max(200, r.height);
      canvas.width = W * dpr; canvas.height = H * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    function project(x, y, z, out) {
      x -= cam.tx; y -= cam.ty; z -= cam.tz;
      var cy = Math.cos(cam.yaw), sy = Math.sin(cam.yaw), cp = Math.cos(cam.pitch), sp = Math.sin(cam.pitch);
      var x1 = x * cy - z * sy, z1 = x * sy + z * cy, y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp + cam.dist;
      var f = Math.min(W, H) * 0.9, k = f / Math.max(20, z2);
      out.x = W / 2 + x1 * k; out.y = H / 2 + y1 * k; out.z = z2; out.s = k; return out;
    }

    function frame(ts) {
      if (!running) return;
      var dt = Math.min(0.05, (ts - last) / 1000 || 0.016); last = ts;
      if (goal) {
        var k = 1 - Math.pow(0.001, dt);
        cam.tx += (goal.x - cam.tx) * k; cam.ty += (goal.y - cam.ty) * k; cam.tz += (goal.z - cam.tz) * k; cam.dist += (goal.d - cam.dist) * k;
        if (Math.abs(goal.x - cam.tx) + Math.abs(goal.z - cam.tz) + Math.abs(goal.d - cam.dist) < 0.5) goal = null;
      } else if (ts - idleSince > 4000) cam.yaw += dt * 0.07;
      ctx.clearRect(0, 0, W, H);
      // far stars
      ctx.fillStyle = '#fff';
      for (var i = 0; i < stars.length; i++) {
        var a = stars[i][0] + cam.yaw * stars[i][2] * 0.4, sx = ((Math.cos(a) * 0.5 + 0.5) * W * 1.1) - W * 0.05, sy = (stars[i][1] * 0.5 + 0.5 + cam.pitch * 0.15) * H;
        ctx.globalAlpha = 0.18 + 0.25 * stars[i][2] * (0.6 + 0.4 * Math.sin(ts / 900 + i)); ctx.fillRect(sx, sy, 1.2 * stars[i][2], 1.2 * stars[i][2]);
      }
      ctx.globalAlpha = 1;
      for (i = 0; i < L.P.length; i++) project(L.P[i].x, L.P[i].y, L.P[i].z, proj[i]);
      // edges
      ctx.lineWidth = 1;
      data.edges.forEach(function (e) {
        var a = proj[e[0]], b = proj[e[1]];
        if (a.z < 10 || b.z < 10) return;
        var lit = hl && (hl[data.nodes[e[0]][0]] || hl[data.nodes[e[1]][0]]);
        var cross = data.nodes[e[0]][2] === data.nodes[e[1]][2] ? 1 : 0.3;
        var al = (hl ? (lit ? 0.5 : 0.03) : (0.09 + 0.03 * Math.min(6, e[2])) * cross) * Math.min(1, 380 / ((a.z + b.z) / 2));
        ctx.strokeStyle = 'hsla(' + L.C[data.nodes[e[0]][2]].hue + ',40%,78%,' + (al * 0.8).toFixed(3) + ')';
        ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
      });
      // stars, far to near
      var idx = proj.map(function (p, n) { return n; }).sort(function (a, b) { return proj[b].z - proj[a].z; });
      ctx.globalCompositeOperation = 'lighter';
      idx.forEach(function (n) {
        var p = proj[n], nd = data.nodes[n]; if (p.z < 10) return;
        var age = Math.max(0, now - nd[3]) / 86400, fresh = Math.max(0.25, 1 - age / 900), on = !hl || hl[nd[0]];
        var base = (5 + Math.min(7, Math.log10(Math.max(10, nd[4])) * 1.1)) * p.s * 0.55;
        var size = base * (on ? (hl ? 2.2 : 1) : 0.7) * (n === hover ? 1.8 : 1);
        if (hl && hl[nd[0]]) size *= 1 + 0.25 * Math.sin(ts / 260 + n);
        ctx.globalAlpha = (on ? 0.3 + 0.55 * fresh : 0.1) * Math.min(1, 520 / p.z);
        ctx.drawImage(sprites[nd[2]], p.x - size * 1.25, p.y - size * 1.25, size * 2.5, size * 2.5);
      });
      ctx.globalCompositeOperation = 'source-over'; ctx.globalAlpha = 1;
      // highlighted rings
      if (hl) idx.forEach(function (n) { var nd = data.nodes[n], p = proj[n]; if (hl[nd[0]] && p.z > 10) { ctx.strokeStyle = 'rgba(255,255,255,.95)'; ctx.lineWidth = 1.2; ctx.beginPath(); ctx.arc(p.x, p.y, 9 + 3 * Math.sin(ts / 300 + n), 0, 6.283); ctx.stroke(); } });
      // constellation names
      ctx.font = '600 11px ui-monospace, Menlo, monospace'; ctx.textAlign = 'center';
      data.clusters.forEach(function (c, i) {
        var q = project(L.C[i].x, L.C[i].y - L.C[i].r * 0.9 - 6, L.C[i].z, { x: 0, y: 0, z: 0, s: 0 }); if (q.z < 10) return;
        ctx.globalAlpha = Math.min(0.9, 430 / q.z) * (hl ? 0.5 : 1); ctx.fillStyle = 'hsl(' + L.C[i].hue + ',55%,80%)'; ctx.fillText(c.name.toUpperCase() + '  ' + c.n, q.x, q.y);
      });
      ctx.globalAlpha = 1;
      if (hover >= 0 && proj[hover]) { var p = proj[hover], nd = data.nodes[hover]; ctx.strokeStyle = '#fff'; ctx.lineWidth = 1.2; ctx.beginPath(); ctx.arc(p.x, p.y, 10, 0, 6.283); ctx.stroke(); }
      requestAnimationFrame(frame);
    }

    // interaction
    var drag = null, pointers = {}, pinch = 0;
    function pos(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    function pick(x, y) {
      var best = -1, bd = 16 * 16;
      for (var i = 0; i < proj.length; i++) { var p = proj[i]; if (p.z < 10) continue; var d = (p.x - x) * (p.x - x) + (p.y - y) * (p.y - y); if (d < bd) { bd = d; best = i; } }
      return best;
    }
    canvas.addEventListener('pointerdown', function (e) { canvas.setPointerCapture(e.pointerId); pointers[e.pointerId] = pos(e); drag = { x: e.clientX, y: e.clientY, moved: 0 }; goal = null; idleSince = performance.now(); if (Object.keys(pointers).length === 2) { var v = Object.keys(pointers).map(function (k) { return pointers[k]; }); pinch = Math.hypot(v[0].x - v[1].x, v[0].y - v[1].y); } });
    canvas.addEventListener('pointermove', function (e) {
      var p = pos(e); idleSince = performance.now();
      if (pointers[e.pointerId]) {
        pointers[e.pointerId] = p;
        var ks = Object.keys(pointers);
        if (ks.length === 2) { var v = ks.map(function (k) { return pointers[k]; }), d = Math.hypot(v[0].x - v[1].x, v[0].y - v[1].y); if (pinch) cam.dist = Math.max(40, Math.min(1400, cam.dist * pinch / d)); pinch = d; return; }
        if (drag) { var dx = e.clientX - drag.x, dy = e.clientY - drag.y; drag.moved += Math.abs(dx) + Math.abs(dy); drag.x = e.clientX; drag.y = e.clientY; cam.yaw += dx * 0.006; cam.pitch = Math.max(-1.4, Math.min(1.4, cam.pitch + dy * 0.006)); }
      } else {
        var h = pick(p.x, p.y); if (h !== hover) { hover = h; canvas.style.cursor = h >= 0 ? 'pointer' : 'grab'; opts.onHover && opts.onHover(h >= 0 ? data.nodes[h] : null, p); }
      }
    });
    canvas.addEventListener('pointerup', function (e) {
      var p = pos(e), moved = drag ? drag.moved : 99; delete pointers[e.pointerId]; pinch = 0; drag = null;
      if (moved < 5) { var h = pick(p.x, p.y); if (h >= 0) opts.onPick && opts.onPick(data.nodes[h], h); else opts.onPick && opts.onPick(null, -1); }
    });
    canvas.addEventListener('pointerleave', function () { if (hover >= 0) { hover = -1; opts.onHover && opts.onHover(null); } });
    canvas.addEventListener('wheel', function (e) { e.preventDefault(); cam.dist = Math.max(40, Math.min(1400, cam.dist * Math.exp(e.deltaY * 0.0012))); goal = null; idleSince = performance.now(); }, { passive: false });
    canvas.style.cursor = 'grab'; canvas.style.touchAction = 'none';
    var ro = root.ResizeObserver ? new ResizeObserver(resize) : null; if (ro) ro.observe(canvas); else root.addEventListener('resize', resize);
    resize(); requestAnimationFrame(frame);

    function centroidOf(ids) {
      var s = { x: 0, y: 0, z: 0 }, n = 0, minx = 1e9, maxx = -1e9, minz = 1e9, maxz = -1e9;
      data.nodes.forEach(function (nd, i) { if (ids[nd[0]]) { var p = L.P[i]; s.x += p.x; s.y += p.y; s.z += p.z; n++; minx = Math.min(minx, p.x); maxx = Math.max(maxx, p.x); minz = Math.min(minz, p.z); maxz = Math.max(maxz, p.z); } });
      return n ? { x: s.x / n, y: s.y / n, z: s.z / n, d: Math.max(70, Math.hypot(maxx - minx, maxz - minz) * 1.9 + 60), n: n } : null;
    }
    return {
      setHighlight: function (ids) { if (!ids || !ids.length) { hl = null; return; } hl = {}; ids.forEach(function (i) { hl[i] = true; }); },
      fly: function (ids) { var m = {}; ids.forEach(function (i) { m[i] = true; }); var c = centroidOf(m); if (c) goal = c; },
      flyCluster: function (ci) { var c = L.C[ci]; if (c) goal = { x: c.x, y: c.y, z: c.z, d: c.r * 4.2 + 50 }; },
      reset: function () { goal = { x: centroid.x / Math.max(1, L.P.length), y: centroid.y / Math.max(1, L.P.length), z: centroid.z / Math.max(1, L.P.length), d: Math.max(120, maxR * 1.9) }; },
      hue: function (ci) { return L.C[ci] ? L.C[ci].hue : 210; },
      count: function () { return data.nodes.length; },
      destroy: function () { running = false; if (ro) ro.disconnect(); else root.removeEventListener('resize', resize); },
    };
  }

  root.CBGalaxy = { create: create, layout: layout };
})(typeof window !== 'undefined' ? window : globalThis);
