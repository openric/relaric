{{-- RelaRiC - Read in your language: a description's main fields machine-translated on request, labelled, not stored (openric/relaric#61).
     Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends($public ? 'layouts.public' : 'layouts.app')
@section('title', __('Read :title in your language', ['title' => $title]))
@section('content')
    @php
        $language = fn ($code) => \App\Description\IsoCodes::name('language', $code);
        $labels = \App\Description\Elements::of($record->standard())->keyBy('notation');
        $back = $public ? route('discover.record', $record->id) : route('records.show', $record);
    @endphp
    <p><a href="{{ $back }}">{{ __('Back to :name', ['name' => $title]) }}</a></p>
    <h1>{{ __('Read :title in your language', ['title' => $title]) }}</h1>
    <form method="get" class="no-print">
        <label for="read-in-language">{{ __('Language') }}</label>
        <select id="read-in-language" name="language">
            @foreach((array) config('workspace.ai.translation_targets') as $code)<option value="{{ $code }}" @selected($code === $result['target'])>{{ $language($code) }} ({{ $code }})</option>@endforeach
        </select>
        <button type="submit">{{ __('Translate') }}</button>
    </form>
    @if($result['problem'])
        <p role="status">{{ $result['problem'] }}</p>
    @else
        <p class="meta" role="note"><strong>{{ __('Machine translation') }}</strong> - {{ __('translated from :from into :to by the AI gateway\'s translation model. It has not been checked by the archive; the description as written, in :from, is the authority.', ['from' => $language($result['source']), 'to' => $language($result['target'])]) }}
            {{ __('Names of people and places and quoted titles are kept as written.') }}</p>
        <dl lang="{{ $result['target'] }}">
            @foreach($result['fields'] as $field)
                <dt lang="{{ app()->getLocale() }}">{{ isset($labels[$field['element']]) ? $labels[$field['element']]->label(\App\Support\Vocab::languages()) : $field['element'] }}</dt>
                @if($field['text'] !== null)
                    <dd>{{ $field['text'] }}@if($field['lost'] > 0) <small class="meta" lang="{{ app()->getLocale() }}">{{ trans_choice('{1} The translation left out one protected name; compare it with the original.|[2,*] The translation left out :count protected names; compare it with the original.', $field['lost']) }}</small>@endif</dd>
                @else
                    <dd lang="{{ app()->getLocale() }}" role="status">{{ $field['reason'] }}</dd>
                @endif
            @endforeach
        </dl>
        @if($review)<p class="no-print"><a href="{{ route('records.translate', $record) }}">{{ __('Translate with AI for review') }}</a> <small>{{ __('A reviewed translation is kept with the description; this one is not.') }}</small></p>@endif
    @endif
@endsection
