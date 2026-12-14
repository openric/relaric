<?php

// OpenRiC Workspace - one result of a lens, ready to show to its reader (ADR 0026): its entities and relations, read again from the catalogue by the IRIs its manifest names, as a graph and as rows. It selects nothing. Where the reader may no longer read everything it names, nothing of it is shown.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Discovery\Graph;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\LensExecution;
use App\Models\Place;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\RicDate;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Relations\RelationTypes;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class LensView
{
    /** The most entities the picture draws; the table has them all. */
    private const DRAWN = 150;

    public const PER_PAGE = 100;

    /** Every entity and relation of the result. */
    public readonly Graph $graph;

    /** @var array<string, true> the IRIs of the entities kept only as context */
    public readonly array $context;

    /** @var Collection<string, Relation> by IRI */
    private Collection $relations;

    /** @var array<string, string> the evidence that may be read, id => IRI */
    private array $evidence;

    private LensReader $reader;

    public function __construct(public readonly LensExecution $execution, ?User $user)
    {
        // A result belongs to who ran it; the public's belongs to everyone.
        if ($execution->result === null || (! $execution->is_public && $execution->user_id !== $user?->id)) {
            throw new LensError(LensError::NOT_AVAILABLE, __('There is no such result.'));
        }
        $manifest = $execution->result->manifest;
        $this->reader = new LensReader($execution->lens->institution, $execution->is_public ? null : $user);
        $this->context = array_fill_keys($manifest['contextOnly'], true);

        $iris = [...$manifest['selected'], ...$manifest['contextOnly']];
        $entities = $this->reader->byIri($iris);
        $asserted = array_column(array_filter($manifest['assertions'], fn ($e) => ! self::arranged($e['id'])), 'id');
        $this->relations = collect(array_chunk($asserted, 1000))->flatMap(fn ($some) => Relation::where('institution_id', $execution->institution_id)->whereIn('iri', $some)
            ->with('assertions.origin.labels', 'assertions.status.labels', 'assertions.user', 'assertions.reviewer', 'certainty.labels', 'role.labels', 'evidence.record.names.nameType', 'evidence.record.names.state', 'dates.property')->get())->keyBy('iri');
        $evidence = $this->relations->flatMap(fn ($r) => $r->evidence->pluck('record_resource_id'))->all();
        $this->evidence = $evidence === [] ? [] : $this->reader->readable('record_resources', $evidence);

        $changed = count($entities) !== count($iris) || $this->relations->count() !== count($asserted);
        foreach ($changed ? [] : $manifest['assertions'] as $e) {
            if (! self::arranged($e['id']) && $this->reader->assertion($this->relations[$e['id']], [$entities[$e['subject']], $entities[$e['object']]], $this->evidence) === null) {
                $changed = true;
                break;
            }
        }
        if ($changed) {
            throw new LensError(LensError::POLICY_CHANGED, __('The catalogue has changed since this lens was run, so its result is no longer shown. Run the lens again.'));
        }

        $this->graph = new Graph($this->reader->view, app(RelationService::class));
        $this->graph->edges = array_map(fn ($e) => ['from' => $e['subject'], 'to' => $e['object'], 'phrase' => $this->phrase($e), 'term' => LensDefinition::prefixed($e['predicate']), 'assertion' => $e], $manifest['assertions']);
        $this->graph->nodes = $this->steps($entities, $execution->revision->definition['seeds']);
        $this->graph->context = $this->context;
        $this->graph->truncated = $manifest['stoppedBy'] !== null;
    }

    /** The picture: the entities nearest the starting points, when there are more than it can draw. */
    public function drawing(): Graph
    {
        if (count($this->graph->nodes) <= self::DRAWN) {
            return $this->graph;
        }
        $some = clone $this->graph;
        uasort($some->nodes, fn ($a, $b) => $a['depth'] <=> $b['depth']);
        $some->nodes = array_slice($some->nodes, 0, self::DRAWN, true);
        $some->edges = array_values(array_filter($some->edges, fn ($e) => isset($some->nodes[$e['from']], $some->nodes[$e['to']])));
        $some->truncated = true;

        return $some;
    }

    /** What an edge rests on: its relation and the evidence that may be read; an arrangement rests on the unit itself. */
    public function basis(array $edge): array
    {
        $relation = $this->relations[$edge['assertion']['id']] ?? null;

        return ['relation' => $relation, 'evidence' => $relation ? $relation->evidence->filter(fn ($e) => isset($this->evidence[$e->record_resource_id]))->pluck('record') : collect(),
            'inferred' => $relation ? $relation->currentAssertions()->filter(fn ($a) => $a->origin?->notation === 'model')->values() : collect()];
    }

    /** Is the edge a unit's own arrangement or holder, with no relation of its own? */
    private static function arranged(string $id): bool
    {
        return ! str_contains($id, '/'.Relation::IRI_SEGMENT.'/');
    }

    private function phrase(array $e): string
    {
        $relation = $this->relations[$e['id']] ?? null;
        if ($relation && $type = RelationTypes::of($relation)) {
            return RelationTypes::phrase($type, true);
        }

        return $e['predicate'] === LensDefinition::HELD_BY ? __('is or was held by') : __('is or was included in');
    }

    /** Each entity with how many steps it is from the nearest starting point, and the entity it was reached from. */
    private function steps(array $entities, array $seeds): array
    {
        $beside = [];
        foreach ($this->graph->edges as $e) {
            $beside[$e['from']][] = $e['to'];
            $beside[$e['to']][] = $e['from'];
        }
        $found = [];
        foreach (array_intersect($seeds, array_keys($entities)) as $iri) {
            $found[$iri] = ['entity' => $entities[$iri], 'depth' => 0, 'parent' => null];
        }
        for ($queue = array_keys($found); $queue !== [];) {
            $iri = array_shift($queue);
            foreach ($beside[$iri] ?? [] as $other) {
                if (! isset($found[$other])) {
                    $found[$other] = ['entity' => $entities[$other], 'depth' => $found[$iri]['depth'] + 1, 'parent' => $iri];
                    $queue[] = $other;
                }
            }
        }

        return $found;
    }

    /** @return list<array{iri: string, label: string, class: string, url: ?string, kind: string, depth: int, context: bool}> */
    public function entities(): array
    {
        return array_map(fn (string $iri) => ['iri' => $iri, 'depth' => $this->graph->nodes[$iri]['depth'], 'context' => isset($this->context[$iri]), 'said' => $this->said($this->graph->nodes[$iri]['entity'])] + $this->graph->describe($iri), array_keys($this->graph->nodes));
    }

    /**
     * The units of description the lens selected, by reference code, each with the record sets above it that the reader
     * may read: where it is arranged, which a lens neither makes nor changes. What it selected besides is counted.
     *
     * @return array{units: list<array{code: ?string, title: string, level: ?string, dates: ?string, extent: ?string, within: list<string>, url: ?string}>, others: int}
     */
    public function inventory(): array
    {
        $view = $this->reader->view;
        $selected = array_filter($this->graph->nodes, fn ($n, $iri) => ! isset($this->context[$iri]), ARRAY_FILTER_USE_BOTH);
        $units = array_filter($selected, fn ($n) => $n['entity'] instanceof RecordResource);
        $above = array_map(fn ($n) => $n['entity']->ancestors(), $units);
        $ids = array_values(array_unique(array_merge([], ...array_values(array_map(fn ($set) => array_map(fn ($a) => $a->id, $set), $above)))));
        $readable = $ids === [] ? [] : $this->reader->readable('record_resources', $ids);
        $rows = [];
        foreach ($units as $iri => $n) {
            $unit = $n['entity'];
            $rows[] = ['code' => $unit->referenceCode(), 'title' => (string) $view->label($unit), 'level' => $unit->level?->label(Vocab::languages()),
                'dates' => $view->value($unit, 'dates-expressed') ?? $unit->dates->first()?->display(), 'extent' => $view->value($unit, 'extent'),
                'within' => array_values(array_filter(array_map(fn ($a) => isset($readable[$a->id]) ? $view->label($a) : null, $above[$iri]))), 'url' => $this->graph->describe($iri)['url']];
        }
        usort($rows, fn ($a, $b) => strnatcasecmp((string) $a['code'], (string) $b['code']) ?: strcmp($a['title'], $b['title']));

        return ['units' => $rows, 'others' => count($selected) - count($rows)];
    }

    /** The dates a timeline leaves out: of a description or a name, not of the thing. */
    private const NOT_ON_A_TIMELINE = ['modification', 'used-from', 'used-to', 'acquisition'];

    /**
     * Every date of the entities and relations in the result, the earliest first, as it is recorded, with where its bar
     * lies between the first and last day of them all; and the entities with no date, which no timeline can place.
     *
     * @return array{rows: list<array{label: string, url: ?string, context: bool, what: string, when: string, uncertain: bool, left: ?float, width: ?float}>, undated: list<array{label: string, url: ?string}>, relations: int, span: ?array{0: string, 1: string}}
     */
    public function timeline(): array
    {
        foreach (collect($this->graph->nodes)->pluck('entity')->filter(fn ($e) => method_exists($e, 'dates'))->groupBy(fn ($e) => $e::class) as $some) {
            (new Models($some->all()))->loadMissing('dates.property.labels', 'dates.qualifier.labels');
        }
        [$dates, $undated, $relations] = [[], [], 0];
        foreach ($this->graph->nodes as $iri => $node) {
            $of = method_exists($node['entity'], 'dates') ? $this->dated($node['entity']->dates) : collect();
            $d = $this->graph->describe($iri);
            foreach ($of as $date) {
                $dates[] = [$date, ['label' => $d['label'], 'url' => $d['url'], 'context' => isset($this->context[$iri])]];
            }
            // A term of a vocabulary has no dates to record.
            if ($of->isEmpty() && ! $node['entity'] instanceof Concept) {
                $undated[] = ['label' => $d['label'], 'url' => $d['url']];
            }
        }
        foreach ($this->graph->edges as $edge) {
            $relation = $this->relations[$edge['assertion']['id']] ?? null;
            $of = $relation ? $this->dated($relation->dates) : collect();
            $relations += $relation && $of->isEmpty() ? 1 : 0;
            foreach ($of as $date) {
                $dates[] = [$date, ['label' => $this->graph->describe($edge['from'])['label'].' - '.$edge['phrase'].' - '.$this->graph->describe($edge['to'])['label'], 'url' => null, 'context' => false]];
            }
        }
        $days = collect($dates)->flatMap(fn ($r) => [$r[0]->earliest, $r[0]->latest])->filter();
        [$first, $last] = [$days->min(), $days->max()];
        $whole = $first ? max(1, $first->diffInDays($last)) : 1;
        $at = fn ($day) => $first->diffInDays($day) / $whole * 100;
        usort($dates, fn ($a, $b) => [($a[0]->earliest ?? $a[0]->latest)?->format('Y-m-d') ?? '', $a[1]['label']] <=> [($b[0]->earliest ?? $b[0]->latest)?->format('Y-m-d') ?? '', $b[1]['label']]);
        $rows = array_map(function (array $r) use ($at) {
            [$date, $row] = $r;
            // A bar only where a day is known; an end that is not recorded is not drawn as though it were.
            [$from, $to] = [$date->earliest ?? $date->latest, $date->latest ?? $date->earliest];

            return $row + ['what' => (string) $date->property->label(Vocab::languages()), 'when' => $date->display(),
                'uncertain' => $date->qualifier_id !== null || $date->earliest === null || $date->latest === null || preg_match('/[~?%X]/', (string) $date->normalized_value) === 1,
                'left' => $from ? min(99.0, round($at($from), 2)) : null, 'width' => $from ? max(1.0, round($at($to) - $at($from), 2)) : null];
        }, $dates);

        return ['rows' => $rows, 'undated' => $undated, 'relations' => $relations, 'span' => $first ? [$first->format('Y'), $last->format('Y')] : null];
    }

    /** @return Collection<int, RicDate> */
    private function dated(Collection $dates): Collection
    {
        return $dates->reject(fn (RicDate $d) => in_array($d->property->notation, self::NOT_ON_A_TIMELINE, true) || ($d->normalized_value === null && $d->expressed === null))->values();
    }

    /**
     * The places in the result that have coordinates of their own in the catalogue, each with what the result relates to
     * it and how; the places without; and the entities the result relates to no place. No place is guessed from another.
     *
     * @return array{points: list<array{label: string, url: ?string, latitude: float, longitude: float, related: list<array{label: string, phrase: string, url: ?string}>}>, bare: list<array{label: string, url: ?string, related: list<array{label: string, phrase: string, url: ?string}>}>, unplaced: list<array{label: string, url: ?string}>}
     */
    public function places(): array
    {
        $is = fn (string $iri) => $this->graph->nodes[$iri]['entity'] instanceof Place;
        [$related, $placed] = [[], []];
        foreach ($this->graph->edges as $edge) {
            if ($is($edge['from']) === $is($edge['to'])) {
                continue;
            }
            [$place, $other] = $is($edge['from']) ? [$edge['from'], $edge['to']] : [$edge['to'], $edge['from']];
            $d = $this->graph->describe($other);
            // The phrase reads from the relation's subject, so both ends are named in its order.
            $related[$place][] = ['label' => $d['label'], 'url' => $d['url'], 'phrase' => $this->graph->describe($edge['from'])['label'].' - '.$edge['phrase'].' - '.$this->graph->describe($edge['to'])['label']];
            $placed[$other] = true;
        }
        [$points, $bare, $unplaced] = [[], [], []];
        foreach ($this->graph->nodes as $iri => $node) {
            $d = $this->graph->describe($iri);
            $said = ['label' => $d['label'], 'url' => $d['url']];
            if (! $is($iri)) {
                isset($placed[$iri]) || $node['entity'] instanceof Concept || $unplaced[] = $said;
            } elseif ($node['entity']->latitude !== null) {
                $points[] = $said + ['latitude' => (float) $node['entity']->latitude, 'longitude' => (float) $node['entity']->longitude, 'related' => $related[$iri] ?? []];
            } else {
                $bare[] = $said + ['related' => $related[$iri] ?? []];
            }
        }

        return ['points' => $points, 'bare' => $bare, 'unplaced' => $unplaced];
    }

    /** What kind of thing it is, in the reader's language: a unit by its level of description, an agent by its type. */
    private function said(Model $entity): string
    {
        return match (true) {
            $entity instanceof RecordResource => (string) ($entity->level?->label(Vocab::languages()) ?? __('Unit of description')),
            $entity instanceof Agent => (string) $entity->agentType?->label(Vocab::languages()),
            $entity instanceof Concept => __('Term'),
            default => __(ucfirst(EntityKinds::noun($entity))),
        };
    }
}
