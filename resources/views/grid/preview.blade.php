{{-- RelaRiC - what a bulk edit from the grid would change, before it is saved (roadmap 25c). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Preview'))
@section('content')
    @php $allowed = collect($rows)->where('allowed', true); $isSort = $data['operation'] === 'sort'; @endphp
    <p><a href="{{ $back }}">{{ __('Back to the grid') }}</a></p>
    <h1>{{ __('Preview') }}</h1>
    @if($rows === [])
        <p role="status">{{ __('This would change nothing.') }}</p>
    @else
        <p>{{ trans_choice('{1} One value would change.|[2,*] :count values would change.', $allowed->count(), ['count' => $allowed->count()]) }}
            @if($allowed->count() < count($rows)) {{ __('Rows marked "not yours to change" are left as they are.') }} @endif
            {{ __('A row edited by someone after this preview is left as it is too.') }}</p>
        <table>
            <caption>{{ $isSort ? __('Sort children by identifier: positions') : $fields[$field] ?? $field }}</caption>
            <thead><tr><th scope="col">{{ __('Unit') }}</th><th scope="col">{{ __('Now') }}</th><th scope="col">{{ __('After') }}</th><th scope="col">{{ __('Note') }}</th></tr></thead>
            <tbody>
            @foreach($rows as $row)
                <tr>
                    <th scope="row"><a href="{{ route('records.show', $row['unit']) }}">{{ $row['unit']->described('title', [$scope['language'], 'en']) ?: __('[Untitled]') }}</a>@if($isSort) <small>{{ $row['unit']->identifier }}</small>@endif</th>
                    <td style="white-space: pre-wrap">{{ $isSort ? (int) $row['before'] + 1 : $row['before'] }}</td>
                    <td style="white-space: pre-wrap">{{ $isSort ? (int) $row['after'] + 1 : $row['after'] }}</td>
                    <td>{{ $row['allowed'] ? '' : __('not yours to change') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($allowed->isNotEmpty())
            <form method="post" action="{{ route('records.grid.bulk') }}">
                @csrf
                <input type="hidden" name="apply" value="1">
                @foreach(array_filter(['scope' => $scope['scope'], 'fonds' => $scope['fonds'], 'q' => $scope['q'], 'language' => $scope['language']]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                @foreach(['operation', 'field', 'find', 'replace', 'value', 'pattern'] as $k)@isset($data[$k])<input type="hidden" name="{{ $k }}" value="{{ $data[$k] }}">@endisset @endforeach
                @foreach($columns as $c)<input type="hidden" name="columns[]" value="{{ $c }}">@endforeach
                @foreach($allowed as $row)<input type="hidden" name="seen[{{ $row['unit']->id }}]" value="{{ $row['before'] }}">@endforeach
                <button type="submit">{{ __('Make these changes') }}</button> <a href="{{ $back }}">{{ __('Cancel') }}</a>
            </form>
        @endif
    @endif
@endsection
