{{-- OpenRiC Workspace - a lens's result, as a graph or as a table from one manifest (ADR 0026). Needs what LensController::represent gives, and $url, a page of it with a query. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($lang = \App\Support\Vocab::languages())
@php($status = $execution->status->notation)
<h1 id="graph-title">{{ $lens->title }}</h1>
@if($status === 'queued' || $status === 'running')
    <p role="status">{{ $status === 'queued' ? __('The lens waits for its turn.') : __('The lens is running.') }} <a href="{{ $url([]) }}">{{ __('Look again') }}</a></p>
    @if($status === 'queued')<form method="post" action="{{ route('lenses.cancel', $execution) }}">@csrf<button type="submit" class="button-secondary">{{ __('Cancel') }}</button></form>@endif
@elseif($problem)
    <p class="error" role="alert">{{ $problem }}</p>
@elseif($status === 'cancelled')
    <p role="status">{{ __('The run was cancelled.') }}</p>
@elseif(! $shown)
    <p role="status">{{ $execution->error_code === \App\Discovery\Lens\LensError::NOT_AVAILABLE ? __('The lens finds nothing you may read.') : __('The lens could not be run. Try again later.') }}</p>
@else
    @php($entities = $shown->entities())
    @php($selected = count(array_filter($entities, fn ($e) => ! $e['context'])))
    @php($manifest = $execution->result->manifest)
    @if($status === 'partial')
        <p role="status"><strong>{{ __('This result is partial.') }}</strong>
            {{ ['nodes' => __('The lens reached the most entities it may gather (:count) before it had followed everything.', ['count' => $execution->limits['nodes']]),
                'edges' => __('The lens reached the most relations it may gather (:count) before it had followed everything.', ['count' => $execution->limits['edges']]),
                'seconds' => __('The lens ran for as long as it may (:count seconds) before it had followed everything.', ['count' => $execution->limits['seconds']])][$manifest['stoppedBy']] ?? '' }}</p>
    @endif
    <p id="graph-desc">{{ __(':selected entities selected, :context kept as context, and :edges relations.', ['selected' => $selected, 'context' => count($entities) - $selected, 'edges' => count($shown->graph->edges)]) }}
        @if($status !== 'partial') {{ isset($edition) ? __('It was complete when it was run, within what could be read then.') : __('Complete within what you may read.') }}@endif</p>
    @foreach($manifest['unknown'] ?? [] as $scope => $told)
        @if($told['count'])<p>{{ $scope === 'temporal'
            ? ($told['policy'] === 'keep' ? trans_choice('{1} For :count entity or relation the catalogue does not say whether its date is in the period; it counted.|[2,*] For :count entities or relations the catalogue does not say whether their date is in the period; they counted.', $told['count'])
                : trans_choice('{1} :count entity or relation was left out, because the catalogue does not say whether its date is in the period.|[2,*] :count entities or relations were left out, because the catalogue does not say whether their date is in the period.', $told['count']))
            : ($told['policy'] === 'keep' ? trans_choice('{1} :count entity is related to no place in the way the lens asks; it was kept.|[2,*] :count entities are related to no place in the way the lens asks; they were kept.', $told['count'])
                : trans_choice('{1} :count entity was left out, because it is related to no place in the way the lens asks.|[2,*] :count entities were left out, because they are related to no place in the way the lens asks.', $told['count'])) }}</p>@endif
    @endforeach
@endif
<details><summary>{{ __('What this lens follows') }}</summary>@include('lenses._described')</details>
@if($shown)
    <p role="group" aria-label="{{ __('View') }}">@foreach($representations as $r)@if($as === $r->notation)<strong aria-current="true">{{ $r->label($lang) }}</strong>@else<a href="{{ $url(['as' => $r->notation]) }}">{{ $r->label($lang) }}</a>@endif @if(! $loop->last) · @endif @endforeach</p>
    @if($as === 'graph')
        @php($graph = $shown->drawing())
        @if(count($graph->nodes) < count($entities))<p class="meta">{{ __('The graph draws the :count entities nearest the start. The table has them all.', ['count' => count($graph->nodes)]) }}</p>@endif
        @if($graph->context !== [])<p class="meta">{{ __('Entities kept as context are marked so, and drawn pale with a dashed edge in the picture.') }}</p>@endif
        @include('discover._graph-drawing', ['same' => __('The table gives the same relations for a screen reader or keyboard.')])
    @elseif(in_array($as, ['inventory', 'timeline', 'map'], true))
        @include('lenses._'.$as)
    @else
        @php($edges = array_slice($shown->graph->edges, ($page - 1) * \App\Discovery\Lens\LensView::PER_PAGE, \App\Discovery\Lens\LensView::PER_PAGE))
        @php($pages = max(1, (int) ceil(max(count($shown->graph->edges), count($entities)) / \App\Discovery\Lens\LensView::PER_PAGE)))
        @php($name = fn (array $d) => $d['label'].($d['context'] ? ' ('.__('context').')' : ''))
        @php($said = fn (string $vocabulary) => \App\Models\Concept::choices(\App\Support\Vocab::BASE.$vocabulary.'/')->get()->mapWithKeys(fn ($c) => [$c->notation => $c->label($lang)]))
        @php([$kindLabels, $statusLabels] = [$said('assertion-kind'), $said('review-status')])
        @php($byIri = array_column($entities, null, 'iri'))
        @if($edges !== [])
        <div role="region" tabindex="0" aria-label="{{ __('Relations') }}" style="overflow-x: auto">
        <table style="min-width: 40rem; overflow-wrap: break-word">
            <caption style="text-align: left">{{ __('Relations') }}</caption>
            <thead><tr><th scope="col">{{ __('From') }}</th><th scope="col">{{ __('Relation') }}</th><th scope="col">{{ __('To') }}</th><th scope="col">{{ __('What it rests on') }}</th></tr></thead>
            <tbody>
            @foreach($edges as $edge)
                @php([$from, $to] = [$byIri[$edge['from']], $byIri[$edge['to']]])
                <tr>
                    <th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">@if($from['url'])<a href="{{ $from['url'] }}">{{ $name($from) }}</a>@else{{ $name($from) }}@endif</th>
                    <td>{{ $edge['phrase'] }} @include('description._ric', ['term' => $edge['term']])</td>
                    <td>@if($to['url'])<a href="{{ $to['url'] }}">{{ $name($to) }}</a>@else{{ $name($to) }}@endif</td>
                    <td>@include('lenses._evidence', ['basis' => $shown->basis($edge), 'assertion' => $edge['assertion']])</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
        @php($rows = array_slice($entities, ($page - 1) * \App\Discovery\Lens\LensView::PER_PAGE, \App\Discovery\Lens\LensView::PER_PAGE))
        @if($rows !== [])
        <div role="region" tabindex="0" aria-label="{{ __('Entities') }}" style="overflow-x: auto">
        <table style="min-width: 40rem; overflow-wrap: break-word">
            <caption style="text-align: left">{{ __('Entities') }}</caption>
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Kind') }}</th><th scope="col">{{ __('Selected or context') }}</th><th scope="col">{{ __('Steps from the start') }}</th></tr></thead>
            <tbody>
            @foreach($rows as $e)
                <tr><th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">@if($e['url'])<a href="{{ $e['url'] }}">{{ $e['label'] }}</a>@else{{ $e['label'] }}@endif</th>
                    <td>{{ $e['said'] }} @include('description._ric', ['term' => $e['class']])</td>
                    <td>{{ $e['context'] ? __('context') : __('selected') }}</td><td>{{ $e['depth'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
        @if($pages > 1)
            <nav aria-label="{{ __('Pages') }}"><p>@if($page > 1)<a href="{{ $url(['as' => 'table', 'page' => $page - 1]) }}">{{ __('Previous') }}</a> · @endif{{ __('Page :page of :pages', ['page' => $page, 'pages' => $pages]) }}@if($page < $pages) · <a href="{{ $url(['as' => 'table', 'page' => $page + 1]) }}">{{ __('Next') }}</a>@endif</p></nav>
        @endif
    @endif
    <details><summary>{{ __('About this result') }}</summary>
        <dl>
            <dt>{{ __('Run') }}</dt><dd>{{ $execution->finished_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i:s') }}, {{ __('revision :number', ['number' => $execution->revision->number]) }}</dd>
            <dt>{{ __('Result') }}</dt><dd><code>{{ $manifest['id'] }}</code></dd>
            <dt>{{ __('Checksum (SHA-256)') }}</dt><dd><code style="overflow-wrap: anywhere">{{ $execution->result->sha256 }}</code>: {{ $execution->result->intact() ? __('matches the result kept') : __('does not match the result kept') }}</dd>
            <dt>{{ __('What can be repeated') }}</dt><dd>{{ __('The result kept can be shown again and checked. The catalogue as it stood is not kept, so running the lens again may find something else.') }}</dd>
        </dl>
    </details>
@endif
