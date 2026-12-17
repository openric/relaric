<?php

// OpenRiC Workspace - the relationship graph around an entity, as the public may see it (WS-009).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// From an entity outward, one or two steps: its relations that stand
// (accepted or disputed), and for a unit of description the unit above it,
// the units inside it and its holder. Every node is an entity the public may
// read, typed by its RiC-O class, with its published name and the page it
// opens; a relation to anything else is left out. Nodes are capped so the
// picture stays readable; the list beside it says when some were left out.

namespace App\Discovery;

use App\Exchange\ExportView;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\Place;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\RicDate;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Relations\RelationTypes;
use Illuminate\Database\Eloquent\Model;

class Graph
{
    public const MAX_NODES = 40;

    /** How many records that share the context are drawn in all, and through any one creator, holder, place or date. */
    public const MAX_SHARED = 20;

    private const SHARED_EACH = 5;

    /** How many units inside a unit are drawn. */
    private const MAX_CHILDREN = 12;

    /** @var array<string, array{entity: Model, depth: int, parent: ?string}> */
    public array $nodes = [];

    /** @var list<array{from: string, to: string, phrase: string, term: ?string, shared?: bool}> */
    public array $edges = [];

    /** @var array<string, string> records drawn because they share a creator, holder, place or date with the one in focus: IRI => the shared node's IRI */
    public array $shared = [];

    public bool $truncated = false;

    /** @var array<string, true> entities shown only because the way to another runs through them (a lens's result, ADR 0026) */
    public array $context = [];

    public function __construct(private ExportView $view, private RelationService $relations) {}

    public function build(Model $root, int $depth = 1): self
    {
        $this->nodes = [$root->getAttribute('iri') => ['entity' => $root, 'depth' => 0, 'parent' => null]];
        $frontier = [$root];
        for ($step = 1; $step <= $depth; $step++) {
            $next = [];
            foreach ($frontier as $entity) {
                foreach ($this->neighbours($entity) as [$other, $phrase, $term, $outward]) {
                    $from = $entity->getAttribute('iri');
                    $to = $other->getAttribute('iri');
                    if (! isset($this->nodes[$to])) {
                        if (count($this->nodes) >= self::MAX_NODES) {
                            $this->truncated = true;

                            continue;
                        }
                        $this->nodes[$to] = ['entity' => $other, 'depth' => $step, 'parent' => $from];
                        $next[] = $other;
                    }
                    [$a, $b] = $outward ? [$from, $to] : [$to, $from];
                    $this->addEdge($a, $b, $phrase, $term);
                }
            }
            $frontier = $next;
        }

        return $this;
    }

    /**
     * A record's context as JIKN ANRI's archive network draws it (17 Dec 2026): its dates as nodes beside its
     * creators, holder and places, and around them, on dashed lines, other records the public may read that share
     * one of them. Only for a record one step out; a lens or a second step keeps the plain graph.
     */
    public function withSharedContext(): self
    {
        $root = array_key_first($this->nodes);
        $record = $root ? $this->nodes[$root]['entity'] : null;
        if (! $record instanceof RecordResource) {
            return $this;
        }
        foreach ($record->dates()->with('property.labels', 'qualifier.labels')->get() as $date) {
            if (! $date->iri || isset($this->nodes[$date->iri]) || ($date->earliest === null && $date->latest === null && ! $date->expressed)) {
                continue;
            }
            $this->nodes[$date->iri] = ['entity' => $date, 'depth' => 1, 'parent' => $root];
            $this->addEdge($root, $date->iri, 'is associated with date', 'rico:isAssociatedWithDate');
        }
        foreach ($this->nodes as $iri => $node) {
            if ($node['depth'] !== 1 || ! ($node['entity'] instanceof Agent || $node['entity'] instanceof Repository || $node['entity'] instanceof Place || $node['entity'] instanceof RicDate)) {
                continue;
            }
            foreach ($this->sharing($node['entity'], $record) as [$other, $phrase, $term, $outward]) {
                if (count($this->shared) >= self::MAX_SHARED) {
                    $this->truncated = true;
                    break 2;
                }
                $to = $other->getAttribute('iri');
                if (isset($this->nodes[$to])) {
                    continue;
                }
                $this->nodes[$to] = ['entity' => $other, 'depth' => 2, 'parent' => $iri];
                $this->shared[$to] = $iri;
                [$a, $b] = $outward ? [$iri, $to] : [$to, $iri];
                $this->edges[] = ['from' => $a, 'to' => $b, 'phrase' => $phrase, 'term' => $term, 'shared' => true];
            }
        }

        return $this;
    }

    /** @return list<array{0: RecordResource, 1: string, 2: ?string, 3: bool}> up to SHARED_EACH other readable records with the same creator, holder, place or date: as neighbours() gives them */
    private function sharing(Model $node, RecordResource $record): array
    {
        if ($node instanceof RicDate) {
            $ids = RicDate::query()->where('subject_table', $record->getTable())->where('subject_id', '!=', $record->id)
                ->where('institution_id', $record->institution_id)->where('earliest', $node->earliest)->where('latest', $node->latest)
                ->limit(4 * self::SHARED_EACH)->pluck('subject_id');
            $candidates = RecordResource::query()->whereIn('id', $ids)->whereNull('deleted_at')->with('names.nameType', 'names.state', 'level.labels')->get()
                ->map(fn ($r) => [$r, 'is associated with date', 'rico:isAssociatedWithDate', false]);
        } elseif ($node instanceof Repository) {
            $candidates = RecordResource::query()->where('repository_id', $node->id)->where('id', '!=', $record->id)->whereNull('deleted_at')
                ->with('names.nameType', 'names.state', 'level.labels')->orderBy('created_at')->limit(4 * self::SHARED_EACH)->get()
                ->map(fn ($r) => [$r, 'is or was held by', 'rico:hasOrHadHolder', false]);
        } else {
            // The records on the other end of its relations, each line named and pointed as the relation is.
            $candidates = collect($this->neighbours($node))->filter(fn ($n) => $n[0] instanceof RecordResource && $n[0]->id !== $record->id);
        }

        return $candidates->filter(fn ($c) => $this->view->readable($c[0]))->unique(fn ($c) => $c[0]->id)->take(self::SHARED_EACH)->values()->all();
    }

    /** @return list<array{0: Model, 1: string, 2: ?string, 3: bool}> neighbour, phrase from the edge's source, RiC term, whether the edge points away from $entity */
    private function neighbours(Model $entity): array
    {
        $found = [];
        foreach ($this->relations->of($entity) as $relation) {
            /** @var Relation $relation */
            if (! in_array($relation->standing(), ['accepted', 'disputed'], true) || ! $this->view->readable($relation->other)) {
                continue;
            }
            $type = RelationTypes::of($relation);
            // The edge runs from the relation's source to its target, so it is named by the property from the source (Graph Traversal 3.1).
            $found[] = [$relation->other, $type['forward'] ?? $relation->relationType->label(['en']), $type['ric_property'] ?? $relation->ricTerm(), $relation->fromSource];
        }
        if ($entity instanceof RecordResource) {
            if ($entity->parent && $this->view->readable($entity->parent)) {
                $found[] = [$entity->parent, 'is or was included in', 'rico:isOrWasIncludedIn', true];
            }
            // The record sets it is also in, and the units also in it (rico:Proxy; roadmap phase 24).
            foreach ($entity->memberships()->with('recordSet.names.state', 'recordSet.level.labels')->get() as $membership) {
                if ($this->view->readable($membership->recordSet)) {
                    $found[] = [$membership->recordSet, 'is or was included in', 'rico:isOrWasIncludedIn', true];
                }
            }
            foreach ($entity->memberProxies()->with('record.names.state', 'record.level.labels')->get() as $membership) {
                if ($this->view->readable($membership->record)) {
                    $found[] = [$membership->record, 'is or was included in', 'rico:isOrWasIncludedIn', false];
                }
            }
            if ($entity->repository && $this->view->readable($entity->repository)) {
                $found[] = [$entity->repository, 'is or was held by', 'rico:hasOrHadHolder', true];
            }
            $children = $entity->children()->with('names.nameType', 'names.state', 'level.labels')->limit(self::MAX_CHILDREN + 1)->get()->filter(fn ($c) => $this->view->readable($c));
            if ($children->count() > self::MAX_CHILDREN) {
                $this->truncated = true;
            }
            foreach ($children->take(self::MAX_CHILDREN) as $child) {
                $found[] = [$child, 'is or was included in', 'rico:isOrWasIncludedIn', false];
            }
        }

        return $found;
    }

    private function addEdge(string $from, string $to, string $phrase, ?string $term): void
    {
        foreach ($this->edges as $edge) {
            if ($edge['from'] === $from && $edge['to'] === $to && $edge['phrase'] === $phrase) {
                return;
            }
        }
        $this->edges[] = ['from' => $from, 'to' => $to, 'phrase' => $phrase, 'term' => $term];
    }

    /** What a node shows: its published name, its RiC-O class and the public page it opens. */
    public function describe(string $iri): array
    {
        $entity = $this->nodes[$iri]['entity'];
        if ($entity instanceof RicDate) {
            return ['label' => $entity->display(), 'class' => 'rico:DateRange', 'url' => null, 'kind' => 'date'];
        }

        return ['label' => (string) (($this->view->label($entity) ?? ($this->view->user ? EntityKinds::label($entity) : null)) ?: $iri), 'class' => $entity instanceof Concept ? 'rico:Concept' : (string) EntityKinds::ricClass($entity),
            'url' => $this->view->user ? EntityKinds::route($entity) : Links::page($entity), 'kind' => EntityKinds::of($entity)];
    }

    /**
     * The graph as an openric:Subgraph (OpenRiC Viewing API), the shape @openric/viewer draws in 2D and 3D: each node
     * its IRI, published name, RiC-O class and page (atomUrl, the field the viewer opens on a click); each edge its
     * phrase and RiC-O term.
     */
    public function subgraph(bool $placed = false): array
    {
        $nodes = [];
        $positions = $placed ? $this->layout() : [];
        foreach (array_keys($this->nodes) as $iri) {
            $d = $this->describe($iri);
            $nodes[] = ['id' => $iri, 'label' => $d['label'].(isset($this->context[$iri]) ? ' ('.__('context').')' : ''), 'type' => $d['class'], 'atomUrl' => $d['url']]
                + ($placed && $d['kind'] === 'repository' ? ['shape' => 'octagon'] : [])
                + (isset($positions[$iri]) ? ['x' => round($positions[$iri]['x'], 1), 'y' => round($positions[$iri]['y'], 1)] : []);
        }

        // A line to a record that only shares the context is dashed (@openric/viewer 0.5.0); the drawing gets the places from layout() when asked.
        return ['@type' => 'openric:Subgraph', 'openric:nodes' => $nodes, 'openric:edges' => array_map(fn ($e) => ['source' => $e['from'], 'target' => $e['to'],
            'label' => $e['phrase'], 'predicate' => $e['term']] + (empty($e['shared']) ? [] : ['style' => 'dashed']), $this->edges)];
    }

    /**
     * Where each node is drawn: the entity in the middle, the first step on a ring around it, the second
     * step on an outer ring beside the node it was reached from.
     *
     * @return array<string, array{x: float, y: float}>
     */
    public function layout(float $inner = 210, float $outer = 390): array
    {
        $positions = [];
        $byDepth = [];
        foreach ($this->nodes as $iri => $node) {
            $byDepth[$node['depth']][] = $iri;
        }
        $angles = [];
        // One entity stands in the middle; a lens's several starting points stand on a small ring around it.
        $roots = $byDepth[0] ?? [];
        foreach ($roots as $i => $iri) {
            $angle = 2 * M_PI * $i / count($roots) - M_PI / 2;
            $positions[$iri] = count($roots) === 1 ? ['x' => 0.0, 'y' => 0.0] : ['x' => 90 * cos($angle), 'y' => 90 * sin($angle)];
        }
        foreach ($byDepth[1] ?? [] as $i => $iri) {
            $angles[$iri] = 2 * M_PI * $i / max(count($byDepth[1]), 1) - M_PI / 2;
            $positions[$iri] = ['x' => $inner * cos($angles[$iri]), 'y' => $inner * sin($angles[$iri])];
        }
        // The second step on the outer ring, and a lens's third on one just outside it.
        foreach ([2 => $outer, 3 => $outer + 60] as $depth => $radius) {
            $outerNodes = $byDepth[$depth] ?? [];
            usort($outerNodes, fn ($a, $b) => ($angles[$this->nodes[$a]['parent']] ?? 0) <=> ($angles[$this->nodes[$b]['parent']] ?? 0));
            foreach ($outerNodes as $i => $iri) {
                $angles[$iri] = 2 * M_PI * $i / max(count($outerNodes), 1) - M_PI / 2;
                $positions[$iri] = ['x' => $radius * cos($angles[$iri]), 'y' => $radius * sin($angles[$iri])];
            }
        }

        return $positions;
    }
}
