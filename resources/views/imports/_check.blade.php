{{-- RelaRiC - what an import's file breaks of its own standard: EAD, EAC and spreadsheets from the report (App\Exchange\Import\FileCheck), RiC-O by openric.org's validator in the browser. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($check = $report['check'] ?? null)
@if($check || $import->format === 'ric-o')
    <h2>{{ __('Validation') }}</h2>
    <p><small>{{ __('Checks the file against the rules of its own format. It does not stop the import; the dry run says what becomes of each entry.') }}</small></p>
@endif
@if($check)
    @if($check['total'] === 0)
        <p>{{ __('The file is valid: no problems were found.') }} {{ __('Checked against :standard.', ['standard' => implode(', ', $check['standards'])]) }}</p>
    @else
        <p><strong>{{ __('Problems found: :count.', ['count' => $check['total']]) }}</strong> {{ __('Checked against :standard.', ['standard' => implode(', ', $check['standards'])]) }}</p>
        <ul>
            @foreach($check['problems'] as $problem)
                <li style="overflow-wrap: anywhere">{{ $problem['message'] }}
                    <details><summary>{{ __('Places: :count', ['count' => $problem['count']]) }}</summary>{{ implode('; ', $problem['places']) }}@if($problem['count'] > count($problem['places'])); ...@endif</details></li>
            @endforeach
        </ul>
        @if($check['total'] > array_sum(array_column($check['problems'], 'count')))<p>{{ __('Only the first :count kinds of problem are listed.', ['count' => count($check['problems'])]) }}</p>@endif
    @endif
@elseif($import->format === 'ric-o')
    <p id="validation-status" aria-live="polite">{{ __('Checking the file. A large file can take a minute.') }}</p>
    <div id="validation-result"></div>
    <noscript><p>{{ __('This check runs in your browser and needs JavaScript.') }}</p></noscript>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (() => {
        const words = {{ \Illuminate\Support\Js::from([
            'against' => __('Checked against :standard.', ['standard' => 'OpenRiC 0.64.0, RiC-O 1.1']), 'valid' => __('The file is valid: no problems were found.'),
            'found' => __('Problems found: :count.'), 'none' => __('No RiC entities were found in the file, so there was nothing to check.'), 'failed' => __('The file could not be checked: :error'),
            'unknown' => __('Not a term of RiC-O 1.1'), 'places' => __('Places: :count'), 'unnamed' => __('An entity without an identifier'),
            'Violation' => __('Problems'), 'Warning' => __('Recommended, but missing'), 'Info' => __('Could be added, where known'),
        ]) }};
        const status = document.getElementById('validation-status'), out = document.getElementById('validation-result');
        // What comes from the file goes in as text, never as HTML.
        const el = (tag, text, parent) => { const node = document.createElement(tag); node.textContent = text; parent.append(node); return node; };
        const list = (title, kinds) => {
            if (!kinds.size) return;
            el('h3', title, out);
            const ul = el('ul', '', out);
            for (const [message, places] of kinds) {
                const li = el('li', message, ul), details = el('details', '', li);
                li.style.overflowWrap = 'anywhere';
                el('summary', words.places.replace(':count', places.count), details);
                if (places.nodes.length) { const nodes = el('ul', '', details); places.nodes.forEach(node => el('li', node, nodes)); }
                else details.remove();
            }
        };
        const failed = error => { status.textContent = words.failed.replace(':error', error); };
        const show = report => {
            if (!report.entities) { status.textContent = words.none; return; }
            const broken = report.results.filter(r => r.severity === 'Violation').length + report.unknown.length;
            status.textContent = (broken ? words.found.replace(':count', broken) : words.valid) + ' ' + words.against;
            list(words.unknown, new Map(report.unknown.map(([name, count]) => ['rico:' + name + ' (' + count + ')', { count, nodes: [] }])));
            for (const severity of ['Violation', 'Warning', 'Info']) {
                const kinds = new Map();
                for (const r of report.results.filter(r => r.severity === severity)) {
                    const places = kinds.get(r.message) || { count: 0, nodes: [] };
                    places.count++;
                    if (places.nodes.length < 20) places.nodes.push(r.node.includes(':') ? r.node : words.unnamed);
                    kinds.set(r.message, places);
                }
                list(words[severity], kinds);
            }
        };
        const worker = new Worker({{ \Illuminate\Support\Js::from(asset('vendor/openric-validator/0.64.0/validate-worker.js')) }});
        worker.onmessage = ({ data }) => { data.error ? failed(data.error) : show(data.report); worker.terminate(); };
        worker.onerror = () => failed('');
        fetch({{ \Illuminate\Support\Js::from(route('imports.file', $import)) }}, { credentials: 'same-origin' }).then(answer => { if (!answer.ok) throw new Error(answer.status); return answer.text(); })
            .then(text => worker.postMessage({ name: '', text })).catch(error => failed(error.message));
    })();
    </script>
@endif
