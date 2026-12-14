<?php

// OpenRiC Workspace - one result of a lens, ready to show to its reader (ADR 0026): its entities and relations, read again from the catalogue by the IRIs its manifest names, as a graph and as rows. It selects nothing. Where the reader may no longer read everything it names, nothing of it is shown.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Discovery\Graph;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\LensExecution;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Relations\RelationTypes;
use App\Support\Vocab;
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
