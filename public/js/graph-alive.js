// RelaRiC - a graph that is alive: light runs along each relation from its subject to its object, well-connected
// entities are larger and glow, and one group after another is lit. Drawn on a canvas over the 2D viewer, so the viewer's
// own shapes, icons and menus stay. It stands still for a reader whose system asks for less motion, and can be paused.
// The idea comes from the animated graph of fabio-rovai/open-ontologies (MIT); no code was taken from it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
window.OpenricAlive = (function () {
  var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
  var mix = function (hex, k) { // towards white, so a dark kind colour shines on the dark ground
    var n = parseInt(String(hex).replace('#', ''), 16), p = [n >> 16 & 255, n >> 8 & 255, n & 255];
    return 'rgb(' + p.map(function (v) { return Math.round(v + (255 - v) * k); }).join(',') + ')';
  };

  // 2D: over a cytoscape graph. A large one (over 60 entities) lights its busiest groups in turn.
  function on2D(cy) {
    var box = cy.container(), c = document.createElement('canvas'), g = c.getContext('2d'), frame = 0, paused = calm.matches, lit = null, held = false, stopped = false;
    c.setAttribute('aria-hidden', 'true');
    c.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:3';
    box.appendChild(c);
    var size = function () { var r = window.devicePixelRatio || 1; c.width = box.clientWidth * r; c.height = box.clientHeight * r; };
    size(); cy.on('resize', size);

    var most = 1, big = false, edges = [];
    var read = function () {
      most = Math.max(1, cy.nodes().max(function (n) { return n.degree(); }).value); big = cy.nodes().length > 60;
      cy.batch(function () {
        cy.nodes().forEach(function (n) {
          var colour = n.data('colour') || '#7dd3fc', s = big ? 11 + 44 * Math.sqrt(n.degree() / most) : null;
          n.scratch('_glow', mix(colour, .55));
          n.style({ 'border-width': 1.5, 'border-color': mix(colour, .45), 'text-outline-color': '#06171b', 'text-outline-width': 2 });
          // A large graph names its busy entities only; the others are named as they are lit.
          if (big) n.style({ width: s, height: s, 'font-size': 23, 'text-max-width': '420px', 'min-zoomed-font-size': 6, 'text-opacity': n.degree() < most * .2 ? 0 : 1 });
        });
        cy.edges().style({ 'line-color': '#9fd8d2', 'target-arrow-color': '#9fd8d2', opacity: big ? .2 : 1, 'line-opacity': big ? 1 : .45, color: '#cfe3e0', width: 1 }); // the line is faint, its name is not
        if (big) cy.edges().style({ 'text-opacity': 0, 'arrow-scale': .5 });
      });
      edges = cy.edges().map(function (e, i) { return { e: e, a: e.source(), b: e.target(), off: (i * .618) % 1, still: e.data('dashed') }; });
    };
    read(); var later = 0; cy.on('add remove', function () { clearTimeout(later); later = setTimeout(function () { if (!stopped) read(); }, 0); });

    var light = function (n) {
      lit = n; var near = n ? n.closedNeighborhood() : null;
      cy.batch(function () {
        cy.nodes().forEach(function (m) { m.style('opacity', !near || near.contains(m) ? 1 : .25); if (big) m.style('text-opacity', m.degree() >= most * .2 || (n && m.same(n)) ? 1 : 0); });
        cy.edges().forEach(function (e) { e.style('opacity', near && near.contains(e) ? (big ? .6 : 1) : big ? (near ? .06 : .2) : (near ? .2 : 1)); });
      });
    };
    cy.on('mouseover', 'node', function (ev) { held = true; light(ev.target); });
    cy.on('mouseout', 'node', function () { held = false; light(null); });

    var draw = function (now) {
      if (stopped) return;
      var r = window.devicePixelRatio || 1, z = Math.min(Math.max(cy.zoom(), .55), 1.6), near = lit ? lit.closedNeighborhood() : null;
      g.setTransform(r, 0, 0, r, 0, 0); g.clearRect(0, 0, c.width, c.height); g.globalCompositeOperation = 'lighter';
      cy.nodes().forEach(function (n) { // the glow: the busier, the wider; it breathes slowly
        var d = n.degree() / most; if (big && d < .12 && !(lit && n === lit)) return;
        if (near && !near.contains(n)) return;
        var p = n.renderedPosition(), breathe = paused ? 1 : 1 + .12 * Math.sin(now / 900 + d * 9), rad = n.renderedWidth() * (lit && n.same(lit) ? 2.1 : 1.35) * breathe;
        var s = g.createRadialGradient(p.x, p.y, n.renderedWidth() * .35, p.x, p.y, rad), col = n.scratch('_glow');
        s.addColorStop(0, col.replace('rgb', 'rgba').replace(')', ',.38)')); s.addColorStop(1, col.replace('rgb', 'rgba').replace(')', ',0)'));
        g.fillStyle = s; g.beginPath(); g.arc(p.x, p.y, rad, 0, 7); g.fill();
      });
      edges.forEach(function (o) { // the light on each relation, subject to object
        if (o.still) return; // a shared-context line is no relation: nothing runs on it
        var on = near && near.contains(o.e); if (near && !on) return;
        var a = o.a.renderedPosition(), b = o.b.renderedPosition(), len = Math.hypot(b.x - a.x, b.y - a.y), n = on || !big ? 2 : 1;
        for (var i = 0; i < n; i++) {
          var t = ((paused ? 0 : now / Math.max(1800, len * 14)) + o.off + i / n) % 1, x = a.x + (b.x - a.x) * t, y = a.y + (b.y - a.y) * t, k = Math.sin(Math.PI * t) * (big && !on ? .8 : 1);
          var w = (big ? 5 : 4) * z * (on ? 1.35 : 1), dx = (b.x - a.x) / (len || 1), dy = (b.y - a.y) / (len || 1), tail = Math.min(26 * z, len * .3);
          var l = g.createLinearGradient(x - dx * tail, y - dy * tail, x, y), rgb = on ? '225,179,79' : '125,232,205';
          l.addColorStop(0, 'rgba(' + rgb + ',0)'); l.addColorStop(1, 'rgba(' + rgb + ',' + (.85 * k) + ')');
          g.strokeStyle = l; g.lineWidth = w * .55; g.beginPath(); g.moveTo(x - dx * tail, y - dy * tail); g.lineTo(x, y); g.stroke();
          g.fillStyle = on ? 'rgba(255,232,178,' + k + ')' : 'rgba(214,255,244,' + k + ')'; g.beginPath(); g.arc(x, y, w * .5, 0, 7); g.fill();
        }
      });
      frame = paused ? 0 : requestAnimationFrame(draw);
    };
    var again = function () { if (paused && !stopped) requestAnimationFrame(draw); };
    cy.on('pan zoom position resize', again);

    // The tour: the busiest groups in turn, until a person takes over.
    var hubs = cy.nodes().toArray().sort(function (a, b) { return b.degree() - a.degree(); }).slice(0, big ? 7 : 0), at = 0;
    var tour = setInterval(function () {
      if (paused || held || !hubs.length) return;
      at++; light(at % 2 ? hubs[((at - 1) / 2) % hubs.length] : null);
    }, 3200);
    var enough = function () { clearInterval(tour); if (!held) light(null); };
    cy.on('tapstart', enough);
    requestAnimationFrame(draw);
    return {
      pause: function (p) { paused = p; if (p) { light(null); again(); } else if (!frame) requestAnimationFrame(draw); },
      paused: function () { return paused; },
      destroy: function () { stopped = true; clearInterval(tour); clearTimeout(later); cancelAnimationFrame(frame); c.remove(); },
    };
  }

  // 3D: the library's own particles, more of them, and a slow turn until a person takes hold.
  function on3D(graph, box) {
    var paused = calm.matches, turn = 0, stopped = false, held = false, angle = 0, dist = 0, rest = 0;
    // The turn waits while the view is being fitted, or it would stop the fitting halfway.
    var fit = graph.zoomToFit; graph.zoomToFit = function (ms, padding) { rest = performance.now() + (ms || 0) + 100; return fit.call(graph, ms, Math.max(padding || 0, 70)); };
    var flow = function () { graph.linkDirectionalParticles(function (l) { return paused || l.dashed ? 0 : 2; }); };
    graph.linkDirectionalParticleWidth(graph.graphData().nodes.length > 60 ? 1.5 : .9).linkDirectionalParticleSpeed(.0045).linkDirectionalParticleColor(function () { return '#d6fff4'; })
      .linkColor(function () { return 'rgba(159,216,210,.35)'; }).backgroundColor('#06171b');
    flow();
    box.addEventListener('pointerdown', function () { held = true; }); box.addEventListener('wheel', function () { held = true; }, { passive: true });
    // The layout settles for some fifteen seconds: fit it early, not only at the end, unless a person has taken hold.
    var fits = [900, 3000].map(function (t) { return setTimeout(function () { if (!stopped && !held) graph.zoomToFit(600, 70); }, t); });
    var step = function () {
      if (stopped) return;
      if (!paused && !held && performance.now() > rest) { var p = graph.cameraPosition(); dist = Math.hypot(p.x, p.z) || 1; angle = Math.atan2(p.x, p.z) + .0022; graph.cameraPosition({ x: dist * Math.sin(angle), y: p.y, z: dist * Math.cos(angle) }); }
      turn = requestAnimationFrame(step);
    };
    turn = requestAnimationFrame(step);
    return { pause: function (p) { paused = p; flow(); }, paused: function () { return paused; }, destroy: function () { stopped = true; fits.forEach(clearTimeout); cancelAnimationFrame(turn); } };
  }
  return { on2D: on2D, on3D: on3D, calm: function () { return calm.matches; } };
})();
