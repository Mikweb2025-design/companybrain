/* SPDX-License-Identifier: AGPL-3.0-or-later
 * "Axon": the cybernetic assistant face. Pure SVG + CSS classes, no assets.
 * make(px) -> { el, set('idle'|'think'|'speak'), look(dx,dy) } */
(function (root) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var SVG = '' +
    '<svg viewBox="0 0 120 120" xmlns="' + NS + '" aria-hidden="true" focusable="false">' +
    '<defs><clipPath id="axd"><circle cx="60" cy="60" r="38"/></clipPath></defs>' +
    '<g class="ax-ring"><circle cx="60" cy="60" r="54" class="ax-arc" stroke-dasharray="86 14 118 14 94 13"/><circle cx="60" cy="60" r="54" class="ax-arc hot" stroke-dasharray="26 313"/></g>' +
    '<circle cx="60" cy="60" r="46" class="ax-tick"/>' +
    '<circle cx="60" cy="60" r="38" class="ax-disc"/>' +
    '<g clip-path="url(#axd)"><rect class="ax-scan" x="22" y="22" width="3" height="76"/></g>' +
    '<g class="ax-eyes"><rect class="ax-eye" x="43" y="48" width="8" height="17" rx="4"/><rect class="ax-eye" x="69" y="48" width="8" height="17" rx="4"/></g>' +
    '<g class="ax-mouth"><rect x="46" y="77" width="3" height="3" rx="1.5"/><rect x="53" y="77" width="3" height="3" rx="1.5"/><rect x="60" y="77" width="3" height="3" rx="1.5"/><rect x="67" y="77" width="3" height="3" rx="1.5"/></g>' +
    '</svg>';
  function make(px) {
    var el = document.createElement('span');
    el.className = 'ax ax-idle';
    el.style.width = el.style.height = (px || 48) + 'px';
    el.innerHTML = SVG;
    var eyes = el.querySelector('.ax-eyes');
    return {
      el: el,
      set: function (s) { el.className = 'ax ax-' + s; },
      look: function (dx, dy) { eyes.style.transform = 'translate(' + dx.toFixed(1) + 'px,' + dy.toFixed(1) + 'px)'; },
    };
  }
  var all = [];
  function track(a) { all.push(a); return a; }
  document.addEventListener('mousemove', function (e) {
    all = all.filter(function (a) { return a.el.isConnected; });
    all.forEach(function (a) {
      var r = a.el.getBoundingClientRect();
      if (!r.width) return;
      var dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2), d = Math.sqrt(dx * dx + dy * dy) || 1, k = Math.min(1, d / 220);
      a.look(dx / d * 4.5 * k, dy / d * 3 * k);
    });
  }, { passive: true });
  root.CBAvatar = { make: function (px) { return track(make(px)); } };
})(window);
