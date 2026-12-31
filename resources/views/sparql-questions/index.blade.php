{{-- RelaRiC - a question in words written as SPARQL through the AI gateway, read, corrected and run only when chosen; the institution's corrected queries (openric/relaric#85). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Ask the graph'))
@section('content')
    <h1>{{ __('Ask the graph') }}</h1>
    <p>{{ __('Ask a question about the published catalogue in words. A language model, reached through the AHG AI gateway, writes it as a SPARQL query. Nothing is run until you have read the query and choose Run the query. Correct it if it is wrong: a query you correct is kept for the institution, and later questions are given it as an example, so the model learns how the institution records things.') }}
        <a href="{{ route('help.article', 'sparql-questions-user-guide') }}">{{ __('Help') }}</a></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    @if($refusal)<p class="error" role="alert">{{ $refusal }}</p>@endif
    @unless($store)<p class="meta">{{ __('No SPARQL endpoint is set up on this installation, so a query can be written and kept but not run.') }}</p>@endunless

    <form method="post" action="{{ route('sparql-questions.ask') }}">@csrf
        <label for="sq-question">{{ __('Your question') }}</label>
        <textarea id="sq-question" name="question" rows="2" maxlength="1000" required style="width: 100%; font: inherit; box-sizing: border-box">{{ old('question', $question ?? '') }}</textarea>
        <button type="submit" @disabled($refusal)>{{ __('Write the query') }}</button>
    </form>

    @isset($query)
        <h2>{{ __('The query') }}</h2>
        @isset($used)<p class="meta">{{ trans_choice('Written by a language model with :count of the institution\'s corrected queries as examples. Nothing has been run.|Written by a language model with :count of the institution\'s corrected queries as examples. Nothing has been run.', $used, ['count' => $used]) }}</p>@endisset
        @if(isset($runnable) && ! $runnable)<p class="error" role="alert">{{ __('This is not a query the endpoint would run (it must be SELECT, ASK, CONSTRUCT or DESCRIBE, never an update or SERVICE). Correct it before running it.') }}</p>@endif
        @if(isset($kept) && $kept)<p role="status">{{ __('Your correction is kept as an example for later questions.') }}</p>@endif
        <form method="post" action="{{ route('sparql-questions.run') }}">@csrf
            <input type="hidden" name="question" value="{{ $question }}">
            <input type="hidden" name="written" value="{{ $written }}">
            <input type="hidden" name="inference" value="{{ $inference }}">
            <label for="sq-query">{{ __('SPARQL query (correct it here if it is wrong)') }}</label> <small class="ric"><code>SPARQL 1.1</code></small>
            <textarea id="sq-query" name="query" rows="12" maxlength="20000" required spellcheck="false" style="width: 100%; font-family: monospace; box-sizing: border-box">{{ $query }}</textarea>
            <label><input type="hidden" name="keep" value="0"><input type="checkbox" name="keep" value="1" checked style="width: auto"> {{ __('If I changed it, keep my correction as an example for later questions') }}</label>
            <button type="submit" @disabled(! $store)>{{ __('Run the query') }}</button>
        </form>
    @endisset

    @if(isset($error) && $error)<p class="error" role="alert">{{ $error }}</p>@endif
    @if(isset($answer) && $answer)
        <h2>{{ __('The answer') }}</h2>
        @if($answer['boolean'] !== null)
            <p><strong>{{ $answer['boolean'] ? __('Yes') : __('No') }}</strong></p>
        @else
            <p class="meta">{{ trans_choice(':count row|:count rows', $answer['total'], ['count' => $answer['total']]) }}@if($answer['total'] > count($answer['rows'])) {{ __('(the first :n are shown)', ['n' => count($answer['rows'])]) }}@endif</p>
            <table><thead><tr>@foreach($answer['vars'] as $var)<th scope="col"><code>?{{ $var }}</code></th>@endforeach</tr></thead>
                <tbody>@forelse($answer['rows'] as $row)<tr>@foreach($answer['vars'] as $var)<td>@if(preg_match('~^https?://~', $row[$var] ?? ''))<a href="{{ $row[$var] }}">{{ $row[$var] }}</a>@else{{ $row[$var] ?? '' }}@endif</td>@endforeach</tr>
                @empty<tr><td colspan="{{ max(1, count($answer['vars'])) }}">{{ __('None.') }}</td></tr>@endforelse</tbody></table>
        @endif
    @endif

    <h2>{{ __('The institution\'s corrected queries') }}</h2>
    <p>{{ __('Each is given to the model as an example with later questions, those sharing most words with the question first. Forget one that is wrong or out of date.') }}</p>
    @forelse($examples as $example)
        <details><summary>{{ $example->question }} <span class="meta">{{ $example->createdBy?->name }}, {{ $example->created_at?->timezone(config('workspace.timezone'))->format('Y-m-d') }}</span></summary>
            <pre style="white-space: pre-wrap">{{ $example->query }}</pre>
            @if($example->written)<details><summary>{{ __('What the model had written') }}</summary><pre style="white-space: pre-wrap">{{ $example->written }}</pre></details>@endif
            <form method="post" action="{{ route('sparql-questions.forget', $example) }}">@csrf<button type="submit">{{ __('Forget this example') }}</button></form>
        </details>
    @empty
        <p>{{ __('None yet.') }}</p>
    @endforelse
@endsection
