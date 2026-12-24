<?php

// RelaRiC - what the catalogue's assistant can say for certain about a large collection (openric/relaric#38), from the
// catalogue itself rather than from a model: the authority records a question names, by any of their names the reader
// may see (other and historical forms included), so the search looks for those too; and, where the catalogue records
// relations of such an authority record, the complete set of them a reader may read, counted by how they relate, with
// a dated timeline in which every event links to the description it comes from. The model is given these as a source;
// the reader sees them as they are, under the answer.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Api\PublicCatalogue;
use App\Discovery\Links;
use App\Exchange\ExportView;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\DescriptionValue;
use App\Models\Institution;
use App\Models\Name;
use App\Models\Relation;
use App\Models\RicDate;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class CollectionFacts
{
    /** Authority records taken from one question, and events shown on a timeline before "and N more". */
    public const AGENTS = 3;

    public const EVENTS = 40;

    /** Dates of a description or a name, not of the thing, as a lens's timeline leaves them out. */
    private const NOT_ON_A_TIMELINE = ['modification', 'used-from', 'used-to', 'acquisition'];

    private function __construct(private Institution $institution, private ExportView $view, private bool $public) {}

    public static function for(Institution $institution, ?User $user, bool $public): self
    {
        $view = $public || $user === null ? (new PublicCatalogue($institution))->view
            : new ExportView($user, $user->mayAnywhere('view-draft', 'description'), null, $institution);

        return new self($institution, $view, $public || $user === null);
    }

    /**
     * The authority records whose name, in a form the reader may see (the authorised name or another), the question
     * contains, longest name first, each with its other visible names.
     *
     * @return list<array{agent: Agent, named: string, others: list<string>}>
     */
    public function named(string $question): array
    {
        // The authorised name is a description value; the other forms (parallel, other, historical, abbreviated) are names.
        $match = fn ($q) => $q->where(['institution_id' => $this->institution->id, 'subject_table' => (new Agent)->getTable()])
            ->whereRaw('char_length(value) >= 4 AND strpos(lower(?), lower(value)) > 0', [$question]);
        $element = Concept::where('iri', Vocab::element('agent-authorised-name'))->value('id');
        $found = $match(DescriptionValue::query())->where('element_id', $element)->limit(50)->get()
            ->concat($match(Name::query())->limit(50)->get())
            ->filter(fn (Model $v) => $this->view->visible($v))->sortByDesc(fn (Model $v) => mb_strlen((string) $v->value));
        $agents = Agent::whereKey($found->pluck('subject_id')->unique())->with('names')->get()->keyBy('id');
        $out = [];
        foreach ($found->groupBy('subject_id') as $id => $values) {
            $agent = $agents->get($id);
            if ($agent === null || ! $this->view->readable($agent) || count($out) >= self::AGENTS) {
                continue;
            }
            $named = (string) $values->first()->value;
            $all = [(string) $this->view->label($agent), ...$agent->names->filter(fn (Name $n) => $this->view->visible($n))->pluck('value')->all()];
            $others = collect($all)->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '' && mb_strtolower($v) !== mb_strtolower($named))
                ->unique(fn ($v) => mb_strtolower($v))->values()->all();
            $out[] = ['agent' => $agent, 'named' => $named, 'others' => $others];
        }

        return $out;
    }

    /**
     * Every relation of the authority record that stands and whose other end the reader may read: how many, by how they
     * relate; and the dates of the relations and of what they relate it to, earliest first, each linked.
     *
     * @return array{label: string, url: ?string, total: int, counts: array<string, int>, events: list<array{when: string, what: string, label: string, url: ?string}>, more: int, undated: int}
     */
    public function graph(Agent $agent): array
    {
        $relations = app(RelationService::class)->of($agent)
            ->filter(fn (Relation $r) => in_array($r->standing(), ['accepted', 'disputed'], true) && $this->view->readable($r->other))->values();
        $counts = $relations->countBy(fn (Relation $r) => $r->phrase())->sortDesc()->all();
        $others = $relations->pluck('other')->unique(fn (Model $m) => $m->getTable().$m->getKey());
        foreach ($others->groupBy(fn (Model $m) => $m::class) as $some) {
            if (method_exists($some->first(), 'dates')) {
                (new \Illuminate\Database\Eloquent\Collection($some->all()))->loadMissing('dates.property.labels', 'dates.qualifier');
            }
        }
        $events = [];
        $undated = 0;
        foreach ($relations as $relation) {
            $label = (string) ($this->view->label($relation->other) ?? EntityKinds::label($relation->other));
            $url = $this->url($relation->other);
            $own = $this->dated($relation->dates);
            $of = method_exists($relation->other, 'dates') ? $this->dated($relation->other->dates) : collect();
            foreach ($own as $date) {
                $events[] = $this->event($date, $relation->phrase(), $label, $url);
            }
            foreach ($of as $date) {
                $events[] = $this->event($date, (string) $date->property->label(Vocab::languages()), $label, $url);
            }
            $undated += $own->isEmpty() && $of->isEmpty() ? 1 : 0;
        }
        usort($events, fn ($a, $b) => [$a['sort'], $a['label']] <=> [$b['sort'], $b['label']]);
        $events = array_map(fn ($e) => array_diff_key($e, ['sort' => true]), $events);

        return ['label' => (string) ($this->view->label($agent) ?? EntityKinds::label($agent)), 'url' => $this->url($agent), 'total' => $relations->count(),
            'counts' => $counts, 'events' => array_slice($events, 0, self::EVENTS), 'more' => max(0, count($events) - self::EVENTS), 'undated' => $undated];
    }

    /** The graph as a source the model may cite: the counts and the timeline, plainly. */
    public static function asText(array $graph): string
    {
        $lines = [__(':n relations recorded in the catalogue', ['n' => $graph['total']]).': '
            .collect($graph['counts'])->map(fn ($n, $phrase) => "$phrase: $n")->join('; ').'.'];
        foreach ($graph['events'] as $e) {
            $lines[] = $e['when'].' - '.$e['what'].' - '.$e['label'];
        }
        if ($graph['more'] > 0) {
            $lines[] = __('and :n more dated events', ['n' => $graph['more']]);
        }

        return implode("\n    ", $lines);
    }

    private function url(Model $entity): ?string
    {
        return $this->public ? Links::page($entity) : EntityKinds::route($entity);
    }

    /** @return Collection<int, RicDate> */
    private function dated(Collection $dates): Collection
    {
        return $dates->reject(fn (RicDate $d) => in_array($d->property?->notation, self::NOT_ON_A_TIMELINE, true) || ($d->normalized_value === null && $d->expressed === null))->values();
    }

    private function event(RicDate $date, string $what, string $label, ?string $url): array
    {
        return ['sort' => ($date->earliest ?? $date->latest)?->format('Y-m-d') ?? '9999', 'when' => $date->display(), 'what' => $what, 'label' => $label, 'url' => $url];
    }
}
