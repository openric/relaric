{{-- OpenRiC Workspace - freeze a lens's result to cite it (ADR 0027). Needs $action, $lens and $sharings (empty: for the public). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
<details @if($errors->any()) open @endif><summary>{{ __('Freeze this result to cite it') }}</summary>
    <p>{{ __('A frozen result keeps what was found under an address of its own, even when the lens is revised or deleted. It copies no description, and shows each reader the result only while they may read everything in it.') }}</p>
    @foreach($errors->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
    <form method="post" action="{{ $action }}">@csrf
        <label for="freeze-title">{{ __('Title') }}</label> <input id="freeze-title" name="title" value="{{ old('title', $lens->title) }}" maxlength="500" required>
        <label for="freeze-creator">{{ __('Made by, as it is cited (Surname, Given name)') }}</label> <input id="freeze-creator" name="creator" value="{{ old('creator', auth()->user()->name) }}" maxlength="200" required>
        @if(count($sharings))
        <fieldset><legend>{{ __('Show this result to') }}</legend>
            @foreach($sharings as $s)
                <label style="font-weight: normal; display: block"><input type="radio" name="sharing" value="{{ $s->notation }}" style="width: auto" @checked(old('sharing', 'private') === $s->notation)> {{ $s->label(\App\Support\Vocab::languages()) }}</label>
            @endforeach
        </fieldset>
        @endif
        <button type="submit" class="button-secondary">{{ __('Freeze the result') }}</button>
    </form>
</details>
