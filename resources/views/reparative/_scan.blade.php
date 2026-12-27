{{-- RelaRiC - the reparative description scan on a record's or an authority record's page (roadmap 2, #72). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($open = \App\Models\LanguageFinding::where(['subject_table' => $subject->getTable(), 'subject_id' => $subject->getKey()])->whereHas('status', fn ($q) => $q->where('notation', 'open'))->count())
<section aria-labelledby="reparative-h">
    <h2 id="reparative-h">{{ __('Wording to review') }}</h2>
    @error('reparative')<p class="error" role="alert">{{ $message }}</p>@enderror
    <p>{{ trans_choice(':n term waits for review.|:n terms wait for review.', $open, ['n' => $open]) }} @if($open)<a href="{{ route('reparative.index') }}">{{ __('Wording to review') }}</a>@endif</p>
    <form method="post" action="{{ route($route, $subject) }}">@csrf
        <button type="submit" class="secondary">{{ __('Scan the wording') }}</button>
        @if($subject instanceof \App\Models\RecordResource)<button type="submit" name="tree" value="1" class="secondary">{{ __('Scan it and everything inside it') }}</button>@endif
    </form>
</section>
