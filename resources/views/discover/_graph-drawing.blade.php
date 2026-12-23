{{-- RelaRiC - a relationship graph drawn: the interactive viewer in 2D and 3D, and the picture for a browser without JavaScript (WS-009; a lens's result too, ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Needs $graph (App\Discovery\Graph), and on the page a heading with the id graph-title and a description with the id graph-desc. --}}
    {{-- The interactive viewer (@openric/viewer, as on openric.org): 2D, or 3D on request; the drawing below stays for a browser without JavaScript. --}}
    <div class="graph-viewer" hidden>
        @if(! empty($canvas))
            {{-- A graph of one's own (after-the-freeze item 19, after NYPL's terms graph): find people, organisations, titles and repositories, add each with what it relates to, and clear it to start again. --}}
            <form class="graph-find" role="search" style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: end; margin: 0 0 .5rem">
                <span><label for="graph-find-q">{{ __('Find a person, organisation, title or repository') }}</label>
                <input type="search" id="graph-find-q" autocomplete="off" maxlength="200" style="min-width: 16rem"></span>
                <button type="submit">{{ __('Find') }}</button>
                <button type="button" class="button-secondary" data-act="clear">{{ __('Clear graph') }}</button>
            </form>
            <ul class="graph-found" aria-live="polite" style="list-style: none; padding: 0; margin: 0 0 .5rem; display: flex; flex-wrap: wrap; gap: .4rem"></ul>
        @endif
        <p role="group" aria-label="{{ __('View') }}" style="margin: 0 0 .5rem">
            <button type="button" data-mode="2d" aria-pressed="true">2D</button>
            <button type="button" data-mode="3d" aria-pressed="false">3D</button>
            <button type="button" data-mode="picture" aria-pressed="false">{{ __('Picture') }}</button>
            <span class="graph-controls" role="group" aria-label="{{ __('Canvas') }}" style="float: right">
                <button type="button" data-act="in" title="{{ __('Zoom in') }}" aria-label="{{ __('Zoom in') }}">+</button>
                <button type="button" data-act="out" title="{{ __('Zoom out') }}" aria-label="{{ __('Zoom out') }}">&minus;</button>
                <button type="button" data-act="fit" title="{{ __('Fit to screen') }}" aria-label="{{ __('Fit to screen') }}">&#x2922;</button>
                <button type="button" data-act="still">{{ __('Pause') }}</button>
                <button type="button" data-act="full" title="{{ __('Full screen') }}" aria-label="{{ __('Full screen') }}">&#x26F6;</button>
            </span>
        </p>
        <div style="position: relative">
            <div id="graph-canvas" aria-hidden="true" style="height: min(70vh, 40rem); background: #06171b; border: 1px solid var(--line)"></div>
            {{-- A node's menu (17 Dec 2026, after NYPL's node actions): open its page, draw its own relations into this graph, or centre the graph on it. --}}
            <div class="graph-menu" role="menu" hidden style="position: absolute; z-index: 5; min-width: 12rem; max-width: 18rem; background: var(--bg, #fff); color: var(--fg, #1b1b1b); border: 1px solid var(--line); border-radius: 4px; box-shadow: 0 4px 14px rgba(0,0,0,.3); padding: .4rem">
                <p class="graph-menu-title" style="margin: 0 0 .3rem; font-weight: 600; font-size: .9rem; overflow-wrap: anywhere"></p>
                <button type="button" role="menuitem" data-item="open" class="button-tertiary" style="display: block; width: 100%; text-align: left">{{ __('Open') }}</button>
                <button type="button" role="menuitem" data-item="expand" class="button-tertiary" style="display: block; width: 100%; text-align: left">{{ __('Expand') }}</button>
                <button type="button" role="menuitem" data-item="centre" class="button-tertiary" style="display: block; width: 100%; text-align: left">{{ __('Centre here') }}</button>
                <button type="button" role="menuitem" data-item="aid" class="button-tertiary" style="display: block; width: 100%; text-align: left">{{ __('View in finding aid') }}</button>
                <p class="graph-menu-none meta" style="margin: .2rem 0 0" hidden>{{ __('This entity has no page of its own.') }}</p>
            </div>
        </div>
        <p class="visually-hidden" aria-live="polite" id="graph-said"></p>
        <p class="meta" id="graph-key"></p>
        <p class="meta">{{ isset($same) ? __('Drag to move, scroll or pinch to zoom; select an entity, or right-click or press and hold it, for its menu: open it, expand it or centre the graph on it.').' '.$same : __('Drag to move, scroll or pinch to zoom; select an entity, or right-click or press and hold it, for its menu: open it, expand it or centre the graph on it. The list below gives the same relationships for a screen reader or keyboard.') }}</p>
    </div>
    <script type="application/json" id="graph-data">@json($graph->subgraph(placed: true))</script>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">.graph-viewer:fullscreen { background: var(--bg, #fff); padding: 1rem; overflow: auto } .graph-viewer:fullscreen #graph-canvas { height: calc(100vh - 7rem) !important }</style>
    @php($positions = $graph->layout())
    @php($colours = ['record' => '#10373e', 'agent' => '#8a4b08', 'repository' => '#5b3d8a', 'place' => '#2f6b2f', 'activity' => '#9b1c1c', 'concept' => '#52606d', 'instantiation' => '#52606d', 'date' => '#5c940d'])
    <div id="graph-picture">
    <svg viewBox="-520 -470 1040 940" role="group" aria-labelledby="graph-title graph-desc" style="width: 100%; max-width: 60rem; height: auto; border: 1px solid var(--line)">
        @foreach($graph->edges as $edge)
            @php([$a, $b] = [$positions[$edge['from']], $positions[$edge['to']]])
            <line x1="{{ round($a['x'], 1) }}" y1="{{ round($a['y'], 1) }}" x2="{{ round($b['x'], 1) }}" y2="{{ round($b['y'], 1) }}" stroke="currentColor" @if(empty($edge['shared'])) stroke-opacity=".35" stroke-width="1.5" @else stroke-opacity=".25" stroke-width="1" stroke-dasharray="5 4" @endif><title>{{ $graph->describe($edge['from'])['label'] }} {{ $edge['phrase'] }} {{ $graph->describe($edge['to'])['label'] }}</title></line>
        @endforeach
        {{-- The names of the lines from the entity in focus, as JIKN ANRI shows them; the shared-context lines go unnamed. --}}
        @foreach($graph->edges as $edge)
            @continue(! empty($edge['shared']) || ($graph->nodes[$edge['from']]['depth'] ?? 1) + ($graph->nodes[$edge['to']]['depth'] ?? 1) !== 1)
            @php([$a, $b] = [$positions[$edge['from']], $positions[$edge['to']]])
            <text x="{{ round(($a['x'] + $b['x']) / 2, 1) }}" y="{{ round(($a['y'] + $b['y']) / 2, 1) }}" text-anchor="middle" font-size="10" fill="currentColor" fill-opacity=".75" paint-order="stroke" stroke="var(--bg, #fff)" stroke-width="3" aria-hidden="true">{{ \Illuminate\Support\Str::limit($edge['phrase'], 28) }}</text>
        @endforeach
        @foreach($graph->nodes as $iri => $node)
            @php($d = $graph->describe($iri))
            @php($p = $positions[$iri])
            @php($r = $node['depth'] === 0 ? 16 : 10)
            @if($d['url'])<a href="{{ $d['url'] }}">@endif
                <g>
                    <title>{{ $d['label'] }} ({{ $d['class'] }})</title>
                    {!! \App\Discovery\Shapes::svg(\App\Discovery\Shapes::KINDS[\App\Discovery\Shapes::kind($d)], $p['x'], $p['y'], $r, 'fill="'.e($colours[$d['kind']] ?? '#52606d').'"'.(isset($graph->context[$iri]) ? ' fill-opacity=".25" stroke="currentColor" stroke-dasharray="3 2"' : '')) !!}
                    <text x="{{ round($p['x'], 1) }}" y="{{ round($p['y'] + $r + 15, 1) }}" text-anchor="middle" font-size="{{ $node['depth'] === 0 ? 15 : 12 }}" fill="currentColor">{{ \Illuminate\Support\Str::limit($d['label'], 30) }}</text>
                </g>
            @if($d['url'])</a>@endif
        @endforeach
    </svg>
    @php($kindsHere = collect(array_keys($graph->nodes))->map(fn ($iri) => \App\Discovery\Shapes::kind($graph->describe($iri)))->unique())
    @php($keyNames = ['record' => __('units of description'), 'person' => __('people and families'), 'organisation' => __('organisations'), 'repository' => __('repositories'), 'place' => __('places'), 'date' => __('dates'), 'activity' => __('activities'), 'rule' => __('rules'), 'concept' => __('subjects')])
    @php($keyColours = ['record' => $colours['record'], 'person' => $colours['agent'], 'organisation' => $colours['agent'], 'repository' => $colours['repository'], 'place' => $colours['place'], 'date' => $colours['date'], 'activity' => $colours['activity'], 'rule' => $colours['concept'], 'concept' => $colours['concept']])
    <p class="meta">{{ __('Key:') }}
        @foreach(array_keys(\App\Discovery\Shapes::KINDS) as $key)
            @continue(! $kindsHere->contains($key))
            <span style="white-space: nowrap; margin-right: .6rem"><svg width="14" height="14" aria-hidden="true" focusable="false" style="vertical-align: middle">{!! \App\Discovery\Shapes::svg(\App\Discovery\Shapes::KINDS[$key], 7, 7, 6, 'fill="'.e($keyColours[$key]).'" stroke="currentColor" stroke-width=".5"') !!}</svg> {{ $keyNames[$key] }}</span>
        @endforeach
        @if($graph->shared)<span style="white-space: nowrap"><svg width="22" height="10" aria-hidden="true" focusable="false" style="vertical-align: middle"><line x1="1" y1="5" x2="21" y2="5" stroke="currentColor" stroke-dasharray="4 3"></line></svg> {{ __('shares a creator, holder, place or date') }}</span>@endif</p>
    </div>

    {{-- Each graph file's address carries its date, so a browser fetches a new viewer as soon as a release brings one (18 Dec 2026). --}}
    <script src="{{ asset('vendor/graph/cytoscape.min.js').'?v='.@filemtime(public_path('vendor/graph/cytoscape.min.js')) }}"></script>
    <script src="{{ asset('js/graph-alive.js').'?v='.@filemtime(public_path('js/graph-alive.js')) }}"></script>
    <script src="{{ asset('vendor/graph/openric-viewer.umd.js').'?v='.@filemtime(public_path('vendor/graph/openric-viewer.umd.js')) }}"></script>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var box = document.querySelector('.graph-viewer'), canvas = document.getElementById('graph-canvas'), picture = document.getElementById('graph-picture');
        if (!box || !window.cytoscape || !window.OpenricViewer) return;
        var data = JSON.parse(document.getElementById('graph-data').textContent), handle = null, loaded3d = null, alive = null, still = window.OpenricAlive ? OpenricAlive.calm() : true;
        var menu = box.querySelector('.graph-menu'), said = document.getElementById('graph-said'), pointer = { x: 40, y: 40 }, current = null, opener = null;
        var api = @json(route('api.graph'));
        // The graph page of an entity, from its public page's address: the kinds the graph is drawn for.
        var graphOf = function (url) { var m = /\/discover\/(records|agents|repositories|places|activities|rules)\/([0-9a-f-]{36})/.exec(url || ''); return m ? @json(url('/discover/graph')) + '/' + m[1] + '/' + m[2] : null; };
        canvas.addEventListener('pointerdown', function (e) { var r = canvas.getBoundingClientRect(); pointer = { x: e.clientX - r.left, y: e.clientY - r.top }; });
        canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        var closeMenu = function () { if (menu.hidden) return; menu.hidden = true; current = null; if (opener) { opener.focus(); opener = null; } };
        var menuFor = function (node, at) {
            current = node; opener = document.activeElement !== document.body ? document.activeElement : null;
            var url = node.atomUrl || null;
            menu.querySelector('.graph-menu-title').textContent = node.label || node.name || node.id;
            menu.querySelector('[data-item="open"]').hidden = !url;
            menu.querySelector('[data-item="expand"]').hidden = !url;
            menu.querySelector('[data-item="centre"]').hidden = !graphOf(url);
            menu.querySelector('[data-item="aid"]').hidden = !(url && node.type === 'rico:RecordSet');
            menu.querySelector('.graph-menu-none').hidden = !!url;
            menu.hidden = false;
            var x = Math.min(Math.max((at && at.x) || 0, 0) + 12, canvas.clientWidth - menu.offsetWidth - 4), y = Math.min(Math.max((at && at.y) || 0, 0) + 12, canvas.clientHeight - menu.offsetHeight - 4);
            menu.style.left = Math.max(x, 4) + 'px'; menu.style.top = Math.max(y, 4) + 'px';
            var first = menu.querySelector('button:not([hidden])'); if (first) first.focus();
        };
        // Expand: the entity's own relations, one step out, from the OpenRiC API, drawn into this graph around it. On a
        // canvas of one's own an entity found is added the same way, around the middle when the graph is empty.
        var expand = function (node) {
            var said_ = function (t) { said.textContent = t; };
            fetch(api + '?depth=1&uri=' + encodeURIComponent(node.id), { headers: { Accept: 'application/ld+json' } })
                .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                .then(function (g) {
                    var nodes = g['openric:nodes'] || [], edges = g['openric:edges'] || [], have = {}, added = 0;
                    if (keyFor) keyFor(nodes);
                    // Kept in the page's data too, so a change to 3D or back draws what was added.
                    var known = {}; data['openric:nodes'].forEach(function (n) { known[n.id] = true; });
                    nodes.forEach(function (n) { if (!known[n.id]) data['openric:nodes'].push(n); });
                    data['openric:edges'] = data['openric:edges'].concat(edges.filter(function (e) { return !data['openric:edges'].some(function (d) { return d.source === e.source && d.target === e.target; }); }));
                    if (handle && handle.add) {
                        handle.nodes().forEach(function (n) { have[n.id()] = true; });
                        var at = handle.getElementById(node.id), centre = at.length ? at.position() : { x: 0, y: 0 }, fresh = nodes.filter(function (n) { return !have[n.id]; });
                        var els = fresh.map(function (n, i) {
                            var a = 2 * Math.PI * i / Math.max(fresh.length, 1);
                            return { group: 'nodes', data: { id: n.id, label: String(n.label || '').substring(0, 30), type: n.type, colour: OpenricViewer.getColour(n), shape: OpenricViewer.getShape(n), icon: OpenricViewer.getIcon ? OpenricViewer.getIcon(n, OpenricViewer.getColour(n)) : null, size: 34, atomUrl: n.atomUrl || null },
                                position: { x: centre.x + 140 * Math.cos(a), y: centre.y + 140 * Math.sin(a) } };
                        });
                        var linked = {}; handle.edges().forEach(function (e) { linked[e.data('source') + ' ' + e.data('target')] = true; });
                        edges.forEach(function (e, i) { if (!linked[e.source + ' ' + e.target]) els.push({ group: 'edges', data: { id: 'x' + Date.now() + '-' + i, source: e.source, target: e.target, label: e.label || e.predicate || '' } }); });
                        handle.add(els); added = fresh.length;
                        handle.animate({ fit: { eles: handle.getElementById(node.id).closedNeighborhood(), padding: 40 } }, { duration: 300 });
                    } else if (handle && handle.graphData) {
                        var d = handle.graphData(); d.nodes.forEach(function (n) { have[n.id] = true; });
                        var more = nodes.filter(function (n) { return !have[n.id]; }).map(function (n) { return { id: n.id, name: n.label || '', colour: OpenricViewer.getColour(n), val: 1, type: n.type, atomUrl: n.atomUrl || null }; });
                        var key = function (l) { return (l.source.id || l.source) + ' ' + (l.target.id || l.target); }, seen = {}; d.links.forEach(function (l) { seen[key(l)] = true; });
                        handle.graphData({ nodes: d.nodes.concat(more), links: d.links.concat(edges.filter(function (e) { return !seen[e.source + ' ' + e.target]; }).map(function (e) { return { source: e.source, target: e.target, label: e.label || e.predicate || '' }; })) });
                        added = more.length;
                    }
                    said_(added ? @json(__('Added :count entities related to :name.')).replace(':count', added).replace(':name', node.label || node.name || '') : @json(__('Everything related to :name is already drawn.')).replace(':name', node.label || node.name || ''));
                }, function () { said_(@json(__('Its relations could not be read.'))); });
        };
        menu.addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b || !current) return;
            var node = current, item = b.dataset.item; opener = null; closeMenu();
            if (item === 'open') open(node);
            if (item === 'expand') expand(node);
            if (item === 'centre') window.location.href = graphOf(node.atomUrl);
            if (item === 'aid') window.location.href = node.atomUrl + '#inside';
        });
        menu.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); closeMenu(); canvas.focus && canvas.focus(); }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                var items = Array.prototype.filter.call(menu.querySelectorAll('button'), function (b) { return !b.hidden; }), i = items.indexOf(document.activeElement);
                items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
            }
        });
        document.addEventListener('click', function (e) { if (!menu.hidden && !menu.contains(e.target) && !canvas.contains(e.target)) closeMenu(); });
        var open = function (node) { var url = node && (node.atomUrl || (node.data && node.data.atomUrl)); if (url) window.location.href = url; };
        // The 3D libraries are large, so they load only when 3D is chosen.
        var load3d = function () {
            if (loaded3d) return loaded3d;
            var urls = [@json(asset('vendor/graph/three.min.js').'?v='.@filemtime(public_path('vendor/graph/three.min.js'))), @json(asset('vendor/graph/three-spritetext.min.js').'?v='.@filemtime(public_path('vendor/graph/three-spritetext.min.js'))), @json(asset('vendor/graph/3d-force-graph.min.js').'?v='.@filemtime(public_path('vendor/graph/3d-force-graph.min.js')))];
            loaded3d = urls.reduce(function (p, url) { return p.then(function () { return new Promise(function (ok, fail) {
                var s = document.createElement('script'); s.src = url; s.onload = ok; s.onerror = fail; document.head.appendChild(s); }); }); }, Promise.resolve());
            return loaded3d;
        };
        var show = function (mode) {
            box.querySelectorAll('button[data-mode]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.mode === mode)); });
            if (alive) alive.destroy(); alive = null;
            if (handle && handle.destroy) handle.destroy(); else if (handle && handle._destructor) handle._destructor();
            closeMenu(); handle = null; canvas.innerHTML = '';
            canvas.hidden = mode === 'picture'; picture.hidden = mode !== 'picture';
            if (mode === '2d') {
                handle = OpenricViewer.init2D(canvas, data, { focus: data['openric:nodes'][0] && data['openric:nodes'][0].id, edgeFontSize: '9px', nodeSize: 34 });
                if (handle && handle.fit) {
                    handle.resize(); handle.fit(undefined, 30);
                    handle.on('tap cxttap taphold', 'node', function (evt) { menuFor(evt.target.data(), evt.renderedPosition); });
                    handle.on('tap', function (evt) { if (evt.target === handle) closeMenu(); });
                    handle.on('pan zoom', closeMenu);
                    if (window.OpenricAlive) { alive = OpenricAlive.on2D(handle); alive.pause(still); }
                }
            }
            controls.hidden = mode === 'picture';
            document.getElementById('graph-key').hidden = mode === 'picture';
            controls.querySelectorAll('[data-act="in"], [data-act="out"]').forEach(function (b) { b.hidden = mode !== '2d'; });
            if (mode === '3d') load3d().then(function () {
                handle = OpenricViewer.init3D(canvas, data, { focus: data['openric:nodes'][0] && data['openric:nodes'][0].id, onNodeClick: function (node) { menuFor(node, pointer); } });
                if (handle && handle.onNodeRightClick) handle.onNodeRightClick(function (node) { menuFor(node, pointer); });
                if (handle && handle.onEngineStop) handle.onEngineStop(function () { handle.zoomToFit(400, 20); });
                if (handle && window.OpenricAlive) { alive = OpenricAlive.on3D(handle, canvas); alive.pause(still); }
            }, function () { show('picture'); });
        };
        box.querySelectorAll('button[data-mode]').forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.mode); }); });
        // Zoom in and out about the middle, fit the whole graph in view, and full screen (after JIKN ANRI).
        var controls = box.querySelector('.graph-controls'), full = controls.querySelector('[data-act="full"]');
        controls.addEventListener('click', function (e) {
            var act = e.target.closest('button') && e.target.closest('button').dataset.act;
            if (act === 'still') { still = !still; stillWord(); if (alive) alive.pause(still); return; }
            if (act === 'full') { if (document.fullscreenElement) document.exitFullscreen(); else if (box.requestFullscreen) box.requestFullscreen(); return; }
            if (!handle) return;
            if (handle.zoom && (act === 'in' || act === 'out')) handle.zoom({ level: handle.zoom() * (act === 'in' ? 1.25 : 0.8), renderedPosition: { x: canvas.clientWidth / 2, y: canvas.clientHeight / 2 } });
            if (act === 'fit') { if (handle.fit) handle.fit(undefined, 24); else if (handle.zoomToFit) handle.zoomToFit(400, 20); }
        });
        // Pause and play (WCAG 2.2.2): the light on the relations stops, and starts stopped where the reader's system asks for less motion.
        var stillButton = controls.querySelector('[data-act="still"]');
        var stillWord = function () { stillButton.textContent = still ? @json(__('Play')) : @json(__('Pause')); };
        stillWord(); stillButton.hidden = !window.OpenricAlive;
        if (!box.requestFullscreen) full.hidden = true;
        document.addEventListener('fullscreenchange', function () {
            if (handle && handle.resize) { handle.resize(); handle.fit(undefined, 24); }
            if (handle && handle.width && handle.height) { handle.width(canvas.clientWidth).height(canvas.clientHeight); }
        });
        // The key's mark for a class: the viewer's own shape and colour, drawn small.
        var mark = function (shape, colour) {
            var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), el;
            svg.setAttribute('width', shape === 'dashed' ? '22' : '14'); svg.setAttribute('height', '14'); svg.setAttribute('aria-hidden', 'true');
            svg.style.cssText = 'vertical-align: middle; margin-right: .3rem';
            var poly = function (n, turn) { var p = []; for (var i = 0; i < n; i++) { var a = turn + 2 * Math.PI * i / n; p.push((7 + 6 * Math.cos(a)).toFixed(1) + ',' + (7 + 6 * Math.sin(a)).toFixed(1)); } el = document.createElementNS(ns, 'polygon'); el.setAttribute('points', p.join(' ')); };
            var sides = { hexagon: [6, 0], octagon: [8, Math.PI / 8], pentagon: [5, -Math.PI / 2], diamond: [4, -Math.PI / 2], triangle: [3, -Math.PI / 2] }[shape];
            if (shape === 'dashed') { el = document.createElementNS(ns, 'line'); el.setAttribute('x1', '1'); el.setAttribute('y1', '7'); el.setAttribute('x2', '21'); el.setAttribute('y2', '7'); el.setAttribute('stroke', 'currentColor'); el.setAttribute('stroke-dasharray', '4 3'); }
            else if (sides) poly(sides[0], sides[1]);
            else if (shape === 'round-rectangle' || shape === 'barrel' || shape === 'tag') { el = document.createElementNS(ns, 'rect'); el.setAttribute('x', '2'); el.setAttribute('y', shape === 'round-rectangle' ? '2' : '3'); el.setAttribute('width', '10'); el.setAttribute('height', shape === 'round-rectangle' ? '10' : '8'); el.setAttribute('rx', shape === 'barrel' ? '4' : '2'); }
            else { el = document.createElementNS(ns, 'circle'); el.setAttribute('cx', '7'); el.setAttribute('cy', '7'); el.setAttribute('r', '6'); }
            if (shape !== 'dashed') el.setAttribute('fill', colour);
            svg.appendChild(el); return svg;
        };
        // The key, from the viewer's own shapes and colours for the classes on this graph.
        var key = document.getElementById('graph-key'), seen = {};
        var keyFor = function (nodes) { nodes.forEach(function (n) {
            var name = String(n.type || '').replace(/^.*:/, '') + (n.shape || '');
            if (seen[name]) return; seen[name] = true;
            var item = document.createElement('span'); item.style.whiteSpace = 'nowrap'; item.style.marginRight = '1rem';
            item.appendChild(mark(OpenricViewer.getShape ? OpenricViewer.getShape(n) : 'ellipse', OpenricViewer.getColour(n)));
            item.appendChild(document.createTextNode(n.shape === 'octagon' ? n.type + ' ' + @json(__('(holder)')) : n.type)); key.appendChild(item);
        }); };
        keyFor(data['openric:nodes']);
        if (data['openric:edges'].some(function (e) { return e.style === 'dashed'; })) {
            var line = document.createElement('span'); line.style.whiteSpace = 'nowrap';
            line.appendChild(mark('dashed', 'currentColor')); line.appendChild(document.createTextNode(@json(__('shares a creator, holder, place or date')))); key.appendChild(line);
        }
        // A canvas of one's own: find by name through the OpenRiC API, add what is chosen, clear it all.
        var find = box.querySelector('.graph-find'), found = box.querySelector('.graph-found');
        if (find) {
            find.addEventListener('submit', function (e) {
                e.preventDefault();
                var q = document.getElementById('graph-find-q').value.trim(); found.textContent = '';
                if (q.length < 2) return;
                fetch(@json(route('api.autocomplete')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : []; }).then(function (items) {
                    if (!items.length) { var none = document.createElement('li'); none.textContent = @json(__('Nothing found for ":query".')).replace(':query', q); found.appendChild(none); return; }
                    items.slice(0, 10).forEach(function (it) {
                        var li = document.createElement('li'), b = document.createElement('button');
                        b.type = 'button'; b.className = 'button-tertiary'; b.textContent = @json(__('Add :name')).replace(':name', it.label);
                        b.addEventListener('click', function () { expand({ id: it.id, label: it.label }); li.remove(); });
                        li.appendChild(b); found.appendChild(li);
                    });
                });
            });
            find.querySelector('[data-act="clear"]').addEventListener('click', function () {
                if (handle && handle.elements) handle.elements().remove(); else if (handle && handle.graphData) handle.graphData({ nodes: [], links: [] });
                data['openric:nodes'] = []; data['openric:edges'] = [];
                key.textContent = ''; seen = {}; found.textContent = ''; said.textContent = @json(__('The graph is empty.'));
            });
        }
        box.hidden = false;
        show('2d');
    })();
    </script>
