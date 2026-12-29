{{-- A description's AI history (openric/relaric#59): every inference a model answered about it, what it proposed and what a
     person did with it, the review status always stated. Staff see what was proposed and who decided; the public sees the
     history only where the institution offers it, and reviewers' names only where it chose so. --}}
@php($lang = \App\Support\Vocab::languages())
<section id="ai-history" aria-labelledby="ai-history-heading">
    <h2 id="ai-history-heading">{{ __('AI history') }}</h2>
    @if($history->isEmpty())
        <p class="meta">{{ __('No AI model has contributed to this description.') }}</p>
    @else
        <p class="meta">{{ __('Every contribution of an AI model to this description, and what a person did with it. Each is signed in the institution\'s log of inferences and can be checked by anyone with the evidence bundle.') }}
            <a href="{{ route('evidence.about') }}">{{ __('What is recorded and how to check it') }}</a></p>
        <table>
            <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Service and model') }}</th><th scope="col">{{ __('Field') }}</th>
                @unless($public)<th scope="col">{{ __('What it proposed') }}</th>@endunless
                <th scope="col">{{ __('What a person did') }}</th><th scope="col">{{ __('Review policy then') }}</th></tr></thead>
            <tbody>
            @foreach($history as $c)
                @php([$i, $p] = [$c['inference'], $c['proposal']])
                <tr>
                    <td>{{ $i->occurred_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }}</td>
                    <td>{{ $i->service->label($lang) }}<br><small><code>{{ $i->model }}</code> {{ $i->model_version }}</small></td>
                    <td>{{ $p?->element?->label($lang) ?? $i->field ?? '-' }}</td>
                    @unless($public)
                        <td>@if($p){{ \Illuminate\Support\Str::limit($p->value, 200) }}@elseif(! $i->succeeded)<small>{{ __('The call failed: :error', ['error' => \Illuminate\Support\Str::limit((string) $i->error, 120)]) }}</small>@else{{ \Illuminate\Support\Str::limit((string) $i->output_excerpt, 200) }}@endif</td>
                    @endunless
                    <td><strong>{{ \App\Ai\Evidence\RecordAiHistory::label($c['status']) }}</strong>
                        @if($p?->reviewed_at)
                            <br><small>@if(! $public || $names){{ __('by :name on :date', ['name' => $p->reviewedBy?->name ?? '-', 'date' => $p->reviewed_at->timezone(config('workspace.timezone'))->format('Y-m-d')]) }}@else{{ __('on :date', ['date' => $p->reviewed_at->timezone(config('workspace.timezone'))->format('Y-m-d')]) }}@endif</small>
                        @endif
                        @if(! $public && $c['status'] === 'edited')<br><small>{{ __('Written: :value', ['value' => \Illuminate\Support\Str::limit((string) $p->accepted_value, 200)]) }}</small>@endif</td>
                    <td>@if($c['policy'])@php($policy = json_decode($c['policy']->policy, true)){{ $policy['requires_human_review'] ? __('A person reviews every output') : __('No review required') }}@else{{ __('No AI system registered then') }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($bundle)<p><a href="{{ $bundle }}">{{ __('Download the evidence bundle') }}</a> · <a href="{{ route('evidence.verifier') }}">{{ __('Verifier') }}</a></p>@endif
    @endif
</section>
