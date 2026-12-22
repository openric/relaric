/*
 * RelaRiC website - the graph on the front page, brought to life: light runs along each relation from its subject to
 * its object, and each entity glows softly in its own colour. Drawn over the picture, which stays as it is for anyone
 * without JavaScript. Still where the reader's system asks for less motion; Pause stops it.
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
(function () {
  'use strict';
  var box = document.querySelector('.living');
  if (!box || !window.requestAnimationFrame) return;
  var NS = 'http://www.w3.org/2000/svg';
  // Where each entity sits in the picture (1600 by 895), and its colour.
  var at = {
    society: [785, 466, '#ffc107', 52], constitution: [785, 68, '#9aa5ad', 33], concerts: [407, 350, '#8b5cf6', 34],
    conductor: [1163, 343, '#9aa5ad', 33], naidoo: [552, 788, '#ef4444', 33], records: [1019, 788, '#4ecdc4', 33]
  };
  // Each relation, from its subject to its object, as the arrows in the picture run.
  var lines = [
    ['constitution', 'society'], ['concerts', 'society'], ['conductor', 'society'],
    ['society', 'naidoo'], ['naidoo', 'conductor'], ['records', 'society']
  ];
  var make = function (name, attrs, parent) {
    var el = document.createElementNS(NS, name);
    for (var k in attrs) el.setAttribute(k, attrs[k]);
    (parent || svg).appendChild(el);
    return el;
  };
  var svg = make('svg', { viewBox: '0 0 1600 895', 'aria-hidden': 'true', focusable: 'false' }, box);
  var defs = make('defs', {});
  var blur = make('filter', { id: 'living-blur', filterUnits: 'userSpaceOnUse', x: 0, y: 0, width: 1600, height: 895 }, defs);
  make('feGaussianBlur', { stdDeviation: '14' }, blur);
  var glows = Object.keys(at).map(function (k, i) {
    var p = at[k];
    return { el: make('circle', { cx: p[0], cy: p[1], r: p[3] * 1.35, fill: p[2], filter: 'url(#living-blur)', opacity: 0 }), phase: i * 1.3 };
  });
  var sparks = lines.map(function (l, i) {
    var a = at[l[0]], b = at[l[1]], len = Math.hypot(b[0] - a[0], b[1] - a[1]);
    // The light leaves the edge of one entity and stops at the edge of the other.
    var ux = (b[0] - a[0]) / len, uy = (b[1] - a[1]) / len;
    return {
      x0: a[0] + ux * a[3], y0: a[1] + uy * a[3], x1: b[0] - ux * b[3], y1: b[1] - uy * b[3], off: (i * 0.37) % 1, speed: 160 / len,
      halo: make('circle', { r: 9, fill: '#fff6d5', filter: 'url(#living-blur)', opacity: 0 }),
      dot: make('circle', { r: 4.5, fill: '#fff6d5', opacity: 0 })
    };
  });
  var button = document.createElement('button');
  button.type = 'button';
  button.className = 'living-pause';
  box.appendChild(button);
  var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
  var paused = !!(calm && calm.matches), seen = true, last = 0, time = 0;
  var word = function () { button.textContent = paused ? 'Play' : 'Pause'; button.setAttribute('aria-label', (paused ? 'Play' : 'Pause') + ' the movement of the graph'); };
  button.addEventListener('click', function () { paused = !paused; word(); if (!paused) go(); });
  word();
  // Nothing is drawn while the picture is out of sight.
  if (window.IntersectionObserver) new IntersectionObserver(function (e) { seen = e[0].isIntersecting; if (seen) go(); }).observe(box);
  var frame = function (now) {
    var dt = last ? Math.min(now - last, 100) / 1000 : 0;
    last = now;
    time += dt;
    glows.forEach(function (g) { g.el.setAttribute('opacity', (0.32 + 0.18 * Math.sin(time * 1.4 + g.phase)).toFixed(3)); });
    sparks.forEach(function (s) {
      var t = (s.off + time * s.speed) % 1, x = s.x0 + (s.x1 - s.x0) * t, y = s.y0 + (s.y1 - s.y0) * t;
      var o = (Math.min(1, t * 6, (1 - t) * 6)).toFixed(3); // fades in as it leaves, out as it arrives
      s.dot.setAttribute('cx', x); s.dot.setAttribute('cy', y); s.dot.setAttribute('opacity', o);
      s.halo.setAttribute('cx', x); s.halo.setAttribute('cy', y); s.halo.setAttribute('opacity', (o * 0.8).toFixed(3));
    });
    if (!running) return; // the still first frame draws once and schedules nothing
    if (!paused && seen) requestAnimationFrame(frame); else { running = false; last = 0; }
  };
  var running = false;
  var go = function () { if (!running && !paused && seen) { running = true; requestAnimationFrame(frame); } };
  // A still first frame: the glows lie around the entities even before anything moves.
  frame(0);
  go();
})();
