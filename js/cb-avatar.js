/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Assistant faces. Looks: four portraits (img/*.jpg) inside a status ring, or the abstract "orb" (pure SVG).
 * make(px) -> { el, set('idle'|'think'|'speak'), look(dx,dy) }; setLook(id) re-renders every live avatar. */
(function (root) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var LOOKS = ['nora', 'marco', 'cyber', 'elena', 'orb'];
  var ORB = '' +
    '<svg viewBox="0 0 120 120" xmlns="' + NS + '" aria-hidden="true" focusable="false">' +
    '<defs><clipPath id="axd"><circle cx="60" cy="60" r="38"/></clipPath></defs>' +
    '<g class="ax-ring"><circle cx="60" cy="60" r="54" class="ax-arc" stroke-dasharray="86 14 118 14 94 13"/><circle cx="60" cy="60" r="54" class="ax-arc hot" stroke-dasharray="26 313"/></g>' +
    '<circle cx="60" cy="60" r="46" class="ax-tick"/><circle cx="60" cy="60" r="38" class="ax-disc"/>' +
    '<g clip-path="url(#axd)"><rect class="ax-scan" x="22" y="22" width="3" height="76"/></g>' +
    '<g class="ax-eyes"><rect class="ax-eye" x="43" y="48" width="8" height="17" rx="4"/><rect class="ax-eye" x="69" y="48" width="8" height="17" rx="4"/></g>' +
    '<g class="ax-mouth"><rect x="46" y="77" width="3" height="3" rx="1.5"/><rect x="53" y="77" width="3" height="3" rx="1.5"/><rect x="60" y="77" width="3" height="3" rx="1.5"/><rect x="67" y="77" width="3" height="3" rx="1.5"/></g></svg>';
  var RING = '<svg class="ax-rg" viewBox="0 0 120 120" xmlns="' + NS + '" aria-hidden="true" focusable="false"><g class="ax-ring"><circle cx="60" cy="60" r="56" class="ax-arc" stroke-dasharray="90 12 120 12 96 12"/><circle cx="60" cy="60" r="56" class="ax-arc hot" stroke-dasharray="28 324"/></g></svg>';
  var cur = 'nora';
  try { var dl = root.CBI && root.CBI.cfg && root.CBI.cfg.assistant_look; if (LOOKS.indexOf(dl) >= 0) cur = dl; } catch (e) { /* ignore */ }
  try { var sv = JSON.parse(localStorage.getItem('cb-assistant') || '{}'); if (LOOKS.indexOf(sv.look) >= 0) cur = sv.look; } catch (e) { /* ignore */ }

  function url(id) {
    try { if (root.OC && root.OC.filePath) return root.OC.filePath('companybrain', 'img', id + '.jpg'); } catch (e) { /* ignore */ }
    return 'img/' + id + '.jpg';
  }
  function paint(el, id) {
    var photo = id !== 'orb';
    el.classList.toggle('ax-photo', photo);
    el.innerHTML = photo ? RING + '<img class="ax-ph" alt="" draggable="false" src="' + url(id) + '"><span class="ax-eq"><i></i><i></i><i></i></span>' : ORB;
  }
  var all = [];
  function make(px, id, track) {
    var el = document.createElement('span');
    el.className = 'ax ax-idle';
    el.style.width = el.style.height = (px || 48) + 'px';
    var a = {
      el: el, id: id || null,
      render: function () { paint(el, a.id || cur); },
      set: function (s) { var p = el.classList.contains('ax-photo'); el.className = 'ax ax-' + s + (p ? ' ax-photo' : ''); },
      look: function (dx, dy) {
        var t = el.querySelector('.ax-eyes') || el.querySelector('.ax-ph');
        if (!t) return;
        if (t.tagName === 'IMG') t.style.transform = 'translate(' + (dx * 0.45).toFixed(1) + 'px,' + (dy * 0.45).toFixed(1) + 'px)';
        else t.style.transform = 'translate(' + dx.toFixed(1) + 'px,' + dy.toFixed(1) + 'px)';
      },
    };
    a.render();
    if (track) all.push(a);
    return a;
  }
  document.addEventListener('mousemove', function (e) {
    all = all.filter(function (a) { return a.el.isConnected; });
    all.forEach(function (a) {
      var r = a.el.getBoundingClientRect();
      if (!r.width) return;
      var dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2), d = Math.sqrt(dx * dx + dy * dy) || 1, k = Math.min(1, d / 220);
      a.look(dx / d * 4.5 * k, dy / d * 3 * k);
    });
  }, { passive: true });
  root.CBAvatar = {
    looks: LOOKS,
    current: function () { return cur; },
    make: function (px) { return make(px, null, true); },
    thumb: function (id, px) { var a = make(px, id, false); return a.el; },
    setLook: function (id) { if (LOOKS.indexOf(id) < 0) return; cur = id; all.forEach(function (a) { a.render(); }); },
  };
})(window);
