{{-- RelaRiC - a lens's result frozen to be cited, for an account or for the public (ADR 0027). Needs what LensController::edition gives. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends($layout)
@section('title', $edition->title)
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    @php($moment = fn ($date) => $date->timezone(config('workspace.timezone'))->format('Y-m-d H:i'))
    <p><a href="{{ route($at === 'lenses.' ? 'lenses.index' : 'discover.lenses') }}">{{ __('Lenses') }}</a></p>
    @if($manages && session('status'))<p role="status">{{ session('status') }}</p>@endif
    @error('lens')<p class="error" role="alert">{{ $message }}</p>@enderror
    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
    @include('lenses._result', ['url' => fn (array $q) => route($at.'cited', [$edition->id] + $q)])
    <p><strong>{{ __('A frozen result') }}</strong>: {{ __('it keeps what the lens found on :run, and does not change when the catalogue does.', ['run' => $moment($execution->finished_at)]) }}</p>
    <h2>{{ __('Cite this result') }}</h2>
    <p style="overflow-wrap: anywhere">{{ $citation }}</p>
    <p>@foreach(\App\Discovery\Lens\Editions::FORMATS as $format)<a href="{{ route($at.'cited.citation', [$edition->id, 'format' => $format]) }}">{{ \App\Research\Citations::FORMATS[$format] }}</a>@if(! $loop->last) · @endif @endforeach</p>
    <dl>
        <dt>{{ __('Persistent IRI') }}</dt><dd><code style="overflow-wrap: anywhere">{{ $edition->iri }}</code></dd>
        <dt>{{ __('Made by') }}</dt><dd>{{ $edition->creator }}</dd>
        <dt>{{ __('Frozen') }}</dt><dd>{{ $moment($edition->created_at) }}</dd>
        @if($at === 'lenses.')<dt>{{ __('Who may see it') }}</dt><dd>{{ $edition->sharing->label($lang) }}</dd>@endif
    </dl>
    @if($shown)<p><a href="{{ route($at.'cited.manifest', $edition->id) }}">{{ __('Download the manifest (JSON)') }}</a>.
        {{ __('As Linked Data:') }} <a href="{{ route($at.'cited.export', $edition->id) }}">JSON-LD</a>, <a href="{{ route($at.'cited.export', [$edition->id, 'format' => 'ttl']) }}">Turtle</a>, <a href="{{ route($at.'cited.export', [$edition->id, 'format' => 'rdf']) }}">RDF/XML</a></p>@endif
    @if($at === 'lenses.')<p class="meta">{{ __('To put this result in a research project\'s replication pack, give its persistent IRI as the data of an analysis result.') }}</p>@endif
    @if($manages)
        @php($public = $edition->sharing->notation === 'public')
        @php($private = $edition->sharing->notation === 'private')
        @if(! $public)
        <h2>{{ __('Who may see it') }}</h2>
        <form method="post" action="{{ route('lenses.cited.share', $edition) }}">@csrf
            <fieldset><legend>{{ __('Show this result to') }}</legend>
                @foreach($sharings as $s)
                    @continue(($s->notation === 'private' && ! $private) || ($s->notation === 'public' && ! $mayPublish))
                    <label style="font-weight: normal; display: block"><input type="radio" name="sharing" value="{{ $s->notation }}" style="width: auto" @checked($edition->sharing_id === $s->id)> {{ $s->label($lang) }}</label>
                @endforeach
                <p class="meta">{{ __('This cannot be narrowed afterwards. Each reader still sees the result only while they may read everything in it.') }}</p>
            </fieldset>
            <button type="submit" class="button-secondary">{{ __('Save') }}</button>
        </form>
        @endif
        @if($private)
        <details><summary>{{ __('Delete the frozen result') }}</summary>
            <p>{{ __('Nobody else has seen it. Its address will then lead nowhere.') }}</p>
            <form method="post" action="{{ route('lenses.cited.destroy', $edition) }}">@csrf<button type="submit">{{ __('Delete the frozen result') }}</button></form>
        </details>
        @else
        <details><summary>{{ __('Withdraw the result') }}</summary>
            <p>{{ __('Its address will say that it was withdrawn, when and why, and show neither its title nor anything in it. This cannot be undone.') }}</p>
            <form method="post" action="{{ route('lenses.cited.withdraw', $edition) }}">@csrf
                <label for="withdraw-reason">{{ __('Why, in words anyone may read') }}</label>
                <textarea id="withdraw-reason" name="reason" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea>
                <button type="submit">{{ __('Withdraw the result') }}</button></form>
        </details>
        @endif
    @endif
@endsection
