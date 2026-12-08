/* SPDX-License-Identifier: AGPL-3.0-or-later
 * "Axon": the cybernetic assistant face. Pure SVG + CSS classes, no assets.
 * make(px) -> { el, set('idle'|'think'|'speak'), look(dx,dy) } */
(function (root) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var SVG = '' +
    '<svg viewBox="0 0 120 120" xmlns="' + NS + '" aria-hidden="true" focusable="false">' +
    '<defs><clipPath id="axv"><rect x="26" y="36" width="68" height="46" rx="22"/></clipPath></defs>' +
    '<ellipse cx="60" cy="113" rx="24" ry="3.5" class="ax-sh"/>' +
    '<g class="ax-float">' +
    '<rect x="5" y="52" width="12" height="24" rx="6" class="ax-ear"/><rect x="103" y="52" width="12" height="24" rx="6" class="ax-ear"/>' +
    '<rect x="14" y="20" width="92" height="80" rx="38" class="ax-head"/>' +
    '<path d="M30 34c6-8 16-11 26-11" class="ax-sheen"/>' +
    '<rect x="26" y="36" width="68" height="46" rx="22" class="ax-visor"/>' +
    '<g clip-path="url(#axv)"><rect class="ax-scan" x="26" y="36" width="3" height="46"/></g>' +
    '<g class="ax-eyes"><rect class="ax-eye" x="43" y="46" width="8" height="18" rx="4"/><rect class="ax-eye" x="69" y="46" width="8" height="18" rx="4"/></g>' +
    '<g class="ax-mouth"><rect x="50" y="71" width="3" height="3" rx="1.5"/><rect x="55.5" y="71" width="3" height="3" rx="1.5"/><rect x="61" y="71" width="3" height="3" rx="1.5"/><rect x="66.5" y="71" width="3" height="3" rx="1.5"/></g>' +
    '<rect x="50" y="88" width="20" height="4" rx="2" class="ax-tip"/>' +
    '</g></svg>';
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
