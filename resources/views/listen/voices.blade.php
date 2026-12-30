{{-- RelaRiC - the voice that reads each language aloud (openric/relaric#62, after Heratio's listen voices, heratio#1853). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Listen voices'))
@section('content')
    <p><a href="{{ route('ai.index') }}">{{ __('Back to AI settings') }}</a></p>
    <h1>{{ __('Listen voices') }}</h1>
    <p>{{ __('Choose the AI gateway voice that reads each language aloud. Use the voice name the gateway publishes for that language. A language left without a voice is not read aloud: readers see a message instead, so text is never read in a voice made for another language. Clear a voice to remove it.') }}
        <a href="{{ route('help.article', 'listen-user-guide') }}">{{ __('Help') }}</a></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <form method="post" action="{{ route('ai.voices.save') }}">
        @csrf
        <table>
            <caption>{{ __('Voice for each language') }}</caption>
            <thead><tr><th scope="col">{{ __('Language') }}</th><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Gateway voice') }}</th><th scope="col">{{ __('Note') }}</th><th scope="col">{{ __('Active') }}</th></tr></thead>
            <tbody>
                @foreach($languages as $code => $name)
                    @php($row = $voices->get($code))
                    <tr><th scope="row">{{ $name }}</th>
                        <td><code>{{ $code }}</code><input type="hidden" name="rows[{{ $loop->index }}][language]" value="{{ $code }}"></td>
                        <td><input name="rows[{{ $loop->index }}][voice]" value="{{ old('rows.'.$loop->index.'.voice', $row->voice ?? '') }}" aria-label="{{ __('Gateway voice for :language', ['language' => $name]) }}" maxlength="191"></td>
                        <td><input name="rows[{{ $loop->index }}][note]" value="{{ $row->note ?? '' }}" aria-label="{{ __('Note for :language', ['language' => $name]) }}" maxlength="255"></td>
                        <td><input type="hidden" name="rows[{{ $loop->index }}][active]" value="0"><input type="checkbox" name="rows[{{ $loop->index }}][active]" value="1" @checked(! $row || $row->active) aria-label="{{ __('Voice for :language is active', ['language' => $name]) }}"></td></tr>
                @endforeach
                @php($next = count($languages))
                <tr><th scope="row">{{ __('Another language') }}</th>
                    <td><input name="rows[{{ $next }}][language]" placeholder="tn" aria-label="{{ __('Language code') }}" maxlength="16"></td>
                    <td><input name="rows[{{ $next }}][voice]" aria-label="{{ __('Gateway voice') }}" maxlength="191"></td>
                    <td><input name="rows[{{ $next }}][note]" aria-label="{{ __('Note') }}" maxlength="255"></td>
                    <td><input type="hidden" name="rows[{{ $next }}][active]" value="1">{{ __('Yes') }}</td></tr>
            </tbody>
        </table>
        <button type="submit">{{ __('Save voices') }}</button>
    </form>
@endsection
