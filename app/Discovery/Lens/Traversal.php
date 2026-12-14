<?php

// OpenRiC Workspace - following the relations a lens names (ADR 0026; OpenRiC CDKR Document 02, section 4): breadth first from its starting points, each entity expanded once at its least depth, in a stable order, so the same catalogue gives the same result. The read check runs before a relation or entity is admitted: what the reader may not read is never walked through, counted or mentioned. Past a limit it stops and says so.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Models\Concept;
use App\Models\Place;
use App\Models\Relation;
use App\Relations\EntityKinds;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Traversal
{
    /** Entities expanded in one query, and the most relations read for them. ponytail: past SCANNED the run is partial; page through the rows if an institution ever needs more. */
    private const CHUNK = 100;

    private const SCANNED = 20000;

    /** @var array<string, array{entity: Model, depth: int, parent: ?string, selected: bool}> by IRI, in the order reached */
    public array $nodes = [];

    /** @var array<string, array{id: string, subject: string, predicate: string, object: string, kind: string, status: string}> */
    public array $edges = [];

    /** The limit that stopped it: nodes, edges or seconds; null when it followed everything it was asked to. */
    public ?string $stopped = null;

    /** What the lens's conditions could not be told of, and what it does with it: temporal and spatial, each with how many. @var array<string, array{policy: string, count: int}> */
    public array $unknown = [];

    private ?Period $period = null;

    /** @var array<string, array<string, true>> what was counted as unknown */
    private array $told = [];

    private float $until;

    /** @param  array{nodes: int, edges: int, seconds: int}  $limits */
    public function __construct(private LensReader $reader, private array $limits) {}

    public function run(LensDefinition $lens): self
    {
        $this->until = microtime(true) + $this->limits['seconds'];
        $this->period = isset($lens->data['temporal']) ? new Period($lens->data['temporal']) : null;
        foreach (['temporal', 'spatial'] as $scope) {
            if (isset($lens->data[$scope])) {
                $this->unknown[$scope] = ['policy' => $lens->data[$scope]['unknown'], 'count' => 0];
            }
        }
        $seeds = $this->reader->byIri($lens->data['seeds']);
        ksort($seeds, SORT_STRING);
        $frontier = [];
        foreach ($seeds as $iri => $entity) {
            if (count($this->nodes) >= $this->limits['nodes']) {
                $this->stopped = 'nodes';
                break;
            }
            $this->nodes[$iri] = $frontier[$iri] = ['entity' => $entity, 'depth' => 0, 'parent' => null];
        }

        for ($depth = 1; $depth <= $lens->data['depth'] && $frontier !== []; $depth++) {
            // Admitted in this step, by IRI, each loaded once the step is over.
            $next = [];
            foreach (array_chunk($frontier, self::CHUNK, true) as $some) {
                foreach ($this->steps($lens, $some) as $from => $steps) {
                    if ($this->overTime()) {
                        break 3;
                    }
                    usort($steps, fn ($a, $b) => [$a['predicate'], $a['to'], $a['id']] <=> [$b['predicate'], $b['to'], $b['id']]);
                    foreach ($steps as $step) {
                        if (isset($this->edges[$step['id']])) {
                            continue;
                        }
                        if (count($this->edges) >= $this->limits['edges']) {
                            $this->stopped = 'edges';
                            break 4;
                        }
                        if (! isset($this->nodes[$step['to']]) && ! isset($next[$step['to']])) {
                            if (count($this->nodes) + count($next) >= $this->limits['nodes']) {
                                $this->stopped ??= 'nodes';

                                continue;
                            }
                            $next[$step['to']] = ['table' => $step['table'], 'key' => $step['key'], 'depth' => $depth, 'parent' => $from];
                        }
                        $this->edges[$step['id']] = ['id' => $step['id'], 'subject' => $step['outward'] ? $from : $step['to'], 'predicate' => $step['predicate'],
                            'object' => $step['outward'] ? $step['to'] : $from, 'kind' => $step['kind'], 'status' => $step['status']];
                    }
                }
                if ($this->overTime()) {
                    break;
                }
            }
            $frontier = $this->admit($next);
            if (in_array($this->stopped, ['edges', 'seconds'], true)) {
                break;
            }
        }
        $this->admit($next ?? []);

        return $this->select($lens);
    }

    /** Load what was admitted and add it, in the order reached. */
    private function admit(array $next): array
    {
        $loaded = [];
        foreach (collect($next)->reject(fn ($n, $iri) => isset($this->nodes[$iri]))->groupBy('table') as $table => $rows) {
            $loaded[$table] = $this->reader->load($table, $rows->pluck('key')->all());
        }
        $added = [];
        foreach ($next as $iri => $n) {
            if (! isset($this->nodes[$iri]) && ($entity = $loaded[$n['table']][$n['key']] ?? null)) {
                $this->nodes[$iri] = $added[$iri] = ['entity' => $entity, 'depth' => $n['depth'], 'parent' => $n['parent']];
            }
        }

        return $added;
    }

    /**
     * The steps out from each of these entities that the lens follows and the reader may take.
     *
     * @param  array<string, array{entity: Model}>  $frontier
     * @return array<string, list<array{id: string, predicate: string, to: string, table: string, key: string, outward: bool, kind: string, status: string}>>
     */
    private function steps(LensDefinition $lens, array $frontier): array
    {
        // [table][id] => IRI, for the entities stepped out from.
        $here = [];
        foreach ($frontier as $iri => $node) {
            $here[$node['entity']->getTable()][$node['entity']->getKey()] = $iri;
        }

        return $this->taken($lens, $frontier, [...$this->relations($lens->data['predicates'], $lens->data['direction'], $here),
            ...$this->arranged($lens, $here['record_resources'] ?? [], $here['repositories'] ?? [])]);
    }

    /** Of these, the steps the reader may take and the lens counts, by the entity each starts from. */
    private function taken(LensDefinition $lens, array $frontier, array $candidates): array
    {
        $steps = array_fill_keys(array_keys($frontier), []);

        $ends = [];
        foreach ($candidates as $c) {
            $ends[$c['table']][] = $c['key'];
        }
        $evidence = [];
        foreach ($candidates as $c) {
            foreach ($c['relation']->evidence ?? [] as $e) {
                $evidence[] = $e->record_resource_id;
            }
        }
        $readable = [];
        foreach ($ends as $table => $ids) {
            $readable[$table] = $this->reader->readable($table, $ids);
        }
        $evidence = $evidence === [] ? [] : $this->reader->readable('record_resources', $evidence);

        foreach ($candidates as $c) {
            $to = $readable[$c['table']][$c['key']] ?? null;
            if ($to === null) {
                continue;
            }
            $said = ['kind' => 'documented', 'status' => 'accepted'];
            if ($relation = $c['relation'] ?? null) {
                // The far end matters only to who may change it, so it is loaded only for a relation not yet accepted.
                $far = in_array($relation->standing(), ['accepted', 'disputed'], true) ? [] : [$this->reader->load($c['table'], [$c['key']])->first()];
                $said = $this->reader->assertion($relation, array_filter([$frontier[$c['from']]['entity'], ...$far]), $evidence);
            }
            if ($said === null || ! in_array($said['kind'], $lens->data['assertionKinds'], true) || ! in_array($said['status'], $lens->data['reviewStatuses'], true)) {
                continue;
            }
            if ($relation && $this->period?->concerns($relation) && ! $this->admits('temporal', $c['id'], $this->period->holds($relation))) {
                continue;
            }
            $steps[$c['from']][] = ['id' => $c['id'], 'predicate' => $c['predicate'], 'to' => $to, 'table' => $c['table'], 'key' => $c['key'], 'outward' => $c['outward']] + $said;
        }

        return $steps;
    }

    /** The relations of these entities with one of these predicates, that way. */
    private function relations(array $predicates, string $direction, array $here): array
    {
        $follow = [];
        foreach (array_intersect_key(LensDefinition::predicates($this->reader->institution->id), array_flip($predicates)) as $iri => $predicate) {
            foreach ($predicate['types'] as $type) {
                $follow[$type] = [$iri, $predicate['symmetric']];
            }
        }
        if ($follow === []) {
            return [];
        }
        $symmetric = array_keys(array_filter($follow, fn ($f) => $f[1]));
        $at = fn ($q, string $end) => $q->where(function ($q) use ($here, $end) {
            foreach ($here as $table => $ids) {
                $q->orWhere(fn ($q) => $q->where("{$end}_table", $table)->whereIn("{$end}_id", array_keys($ids)));
            }
        });
        $rows = Relation::where('institution_id', $this->reader->institution->id)->whereIn('relation_type_id', array_keys($follow))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $at($q, 'source')->when($direction === 'in', fn ($q) => $q->whereIn('relation_type_id', $symmetric)))
                ->orWhere(fn ($q) => $at($q, 'target')->when($direction === 'out', fn ($q) => $q->whereIn('relation_type_id', $symmetric))))
            ->with('assertions.origin', 'assertions.status', 'evidence', ...($this->period ? ['dates.property'] : []))->orderBy('iri')->limit(self::SCANNED + 1)->get();
        $this->scanned($rows->count());

        $found = [];
        foreach ($rows->take(self::SCANNED) as $r) {
            [$predicate, $both] = $follow[$r->relation_type_id];
            foreach ([['source', 'target', true], ['target', 'source', false]] as [$near, $far, $outward]) {
                $from = $here[$r->getAttribute("{$near}_table")][$r->getAttribute("{$near}_id")] ?? null;
                if ($from !== null && ($both || $direction === 'both' || $direction === ($outward ? 'out' : 'in'))) {
                    $found[] = ['id' => $r->iri, 'predicate' => $predicate, 'from' => $from, 'table' => $r->getAttribute("{$far}_table"), 'key' => $r->getAttribute("{$far}_id"),
                        'outward' => $outward, 'relation' => $r];
                }
            }
        }

        return $found;
    }

    /** How these units are arranged and held: the unit above, the other record sets one is in, what is inside, and the repository. */
    private function arranged(LensDefinition $lens, array $units, array $repositories): array
    {
        $found = [];
        $follows = fn (string $predicate, string $way) => in_array($predicate, $lens->data['predicates'], true) && in_array($lens->data['direction'], [$way, 'both'], true);
        $records = fn () => DB::table('record_resources')->where('institution_id', $this->reader->institution->id)->whereNull('deleted_at')->orderBy('iri')->limit(self::SCANNED + 1);
        $memberships = fn () => DB::table('record_memberships')->where('institution_id', $this->reader->institution->id)->whereNull('deleted_at')->orderBy('iri')->limit(self::SCANNED + 1);
        $add = function ($rows, array $here, string $near, string $far, string $predicate, bool $outward, callable $id, string $table = 'record_resources') use (&$found) {
            $this->scanned($rows->count());
            foreach ($rows->take(self::SCANNED) as $r) {
                $found[] = ['id' => $id($r), 'predicate' => $predicate, 'from' => $here[$r->$near], 'table' => $table, 'key' => $r->$far, 'outward' => $outward];
            }
        };
        // An arrangement has no relation row of its own, so its identity is the unit's, and what about the unit says it.
        $parent = fn ($r) => $r->iri.'#parent';
        $holder = fn ($r) => $r->iri.'#holder';
        $member = fn ($r) => $r->iri;
        if ($units !== [] && $follows(LensDefinition::INCLUDED_IN, 'out')) {
            $add($records()->whereIn('id', array_keys($units))->whereNotNull('parent_id')->get(['id', 'iri', 'parent_id']), $units, 'id', 'parent_id', LensDefinition::INCLUDED_IN, true, $parent);
            $add($memberships()->whereIn('record_resource_id', array_keys($units))->get(), $units, 'record_resource_id', 'record_set_id', LensDefinition::INCLUDED_IN, true, $member);
        }
        if ($units !== [] && $follows(LensDefinition::INCLUDED_IN, 'in')) {
            $add($records()->whereIn('parent_id', array_keys($units))->get(['id', 'iri', 'parent_id']), $units, 'parent_id', 'id', LensDefinition::INCLUDED_IN, false, $parent);
            $add($memberships()->whereIn('record_set_id', array_keys($units))->get(), $units, 'record_set_id', 'record_resource_id', LensDefinition::INCLUDED_IN, false, $member);
        }
        if ($units !== [] && $follows(LensDefinition::HELD_BY, 'out')) {
            $add($records()->whereIn('id', array_keys($units))->whereNotNull('repository_id')->get(['id', 'iri', 'repository_id']), $units, 'id', 'repository_id', LensDefinition::HELD_BY, true, $holder, 'repositories');
        }
        if ($repositories !== [] && $follows(LensDefinition::HELD_BY, 'in')) {
            $add($records()->whereIn('repository_id', array_keys($repositories))->get(['id', 'iri', 'repository_id']), $repositories, 'repository_id', 'id', LensDefinition::HELD_BY, false, $holder);
        }

        return $found;
    }

    /** Mark what the lens selects, and keep the rest only where the way to a selected entity runs through it. */
    private function select(LensDefinition $lens): self
    {
        $asked = array_filter($this->nodes, fn ($n) => $lens->selects(self::type($n['entity'])));
        if ($this->period) {
            foreach (collect($asked)->pluck('entity')->filter(fn ($e) => $this->period->concerns($e))->groupBy(fn ($e) => $e::class) as $some) {
                (new Models($some->all()))->loadMissing('dates.property');
            }
            $asked = array_filter($asked, fn ($n, $iri) => ! $this->period->concerns($n['entity']) || $this->admits('temporal', $iri, $this->period->holds($n['entity'])), ARRAY_FILTER_USE_BOTH);
        }
        $where = isset($lens->data['spatial']) ? $this->placed($lens, $asked) : [];
        $keep = [];
        foreach (array_keys($this->nodes) as $iri) {
            $this->nodes[$iri]['selected'] = isset($asked[$iri]) && ($where[$iri] ?? true) !== false;
            if ($this->nodes[$iri]['selected']) {
                for ($at = $iri; $at !== null && ! isset($keep[$at]); $at = $this->nodes[$at]['parent']) {
                    $keep[$at] = true;
                }
                // The places it was selected for, so that the result says why and every reader's check covers them.
                $keep += array_fill_keys(is_array($where[$iri] ?? null) ? $where[$iri] : [], true);
            }
        }
        $this->nodes = array_intersect_key($this->nodes, $keep);
        $this->edges = array_filter($this->edges, fn ($e) => isset($this->nodes[$e['subject']], $this->nodes[$e['object']]));

        return $this;
    }

    /** Whether what was asked of it lets it through; what cannot be told is counted once, and goes as the lens says. */
    private function admits(string $scope, string $what, ?bool $answer): bool
    {
        if ($answer === null && ! isset($this->told[$scope][$what])) {
            $this->told[$scope][$what] = true;
            $this->unknown[$scope]['count']++;
        }

        return $answer ?? $this->unknown[$scope]['policy'] === 'keep';
    }

    /**
     * Where these entities are, by the relations to a place the lens names: for each the places it asks for that it is
     * related to, true where the condition asks nothing of it or where that is not known and is kept, or false. The
     * relation and the place join the result, as its reason.
     *
     * @param  array<string, array{entity: Model}>  $asked
     * @return array<string, bool|list<string>>
     */
    private function placed(LensDefinition $lens, array $asked): array
    {
        $scope = $lens->data['spatial'];
        $wanted = $this->reader->byIri($scope['places']);
        for ($some = $wanted; $scope['within'] && $some !== []; $some = array_diff_key($inside, $wanted), $wanted += $some) {
            $ids = Place::whereIn('parent_id', array_map(fn ($p) => $p->getKey(), $some))->whereNull('deleted_at')->pluck('id')->all();
            $inside = $ids === [] ? [] : $this->reader->load('places', array_keys($this->reader->readable('places', $ids)))->keyBy('iri')->all();
        }
        $roles = array_intersect_key(LensDefinition::placeRoles($this->reader->institution->id), array_flip($scope['roles']));
        $kinds = array_values(array_unique(array_merge(...array_values(array_map(fn ($r) => array_merge(...array_map(EntityKinds::expand(...), $r['kinds'])), $roles)))));
        $found = [];
        $here = [];
        foreach ($asked as $iri => $node) {
            if ($node['entity'] instanceof Place) {
                $found[$iri] = isset($wanted[$iri]);
            } elseif (EntityKinds::matchesAny($node['entity'], $kinds)) {
                $here[$node['entity']->getTable()][$node['entity']->getKey()] = $iri;
            }
        }
        foreach ($here as $table => $ids) {
            foreach (array_chunk($ids, self::CHUNK, true) as $some) {
                $from = array_intersect_key($asked, array_flip($some));
                $places = array_filter($this->relations($scope['roles'], 'both', [$table => $some]), fn ($c) => $c['table'] === 'places');
                foreach ($this->taken($lens, $from, $places) as $iri => $steps) {
                    $there = array_values(array_filter($steps, fn ($s) => isset($wanted[$s['to']])));
                    if ($there === []) {
                        $found[$iri] = $this->admits('spatial', $iri, $steps === [] ? null : false);

                        continue;
                    }
                    foreach ($there as $step) {
                        if (! isset($this->nodes[$step['to']]) && count($this->nodes) >= $this->limits['nodes'] || ! isset($this->edges[$step['id']]) && count($this->edges) >= $this->limits['edges']) {
                            $this->stopped ??= count($this->nodes) >= $this->limits['nodes'] ? 'nodes' : 'edges';
                            $found[$iri] ??= false;

                            continue;
                        }
                        $this->nodes[$step['to']] ??= ['entity' => $wanted[$step['to']], 'depth' => $this->nodes[$iri]['depth'] + 1, 'parent' => $iri];
                        $this->edges[$step['id']] ??= ['id' => $step['id'], 'subject' => $step['outward'] ? $iri : $step['to'], 'predicate' => $step['predicate'],
                            'object' => $step['outward'] ? $step['to'] : $iri, 'kind' => $step['kind'], 'status' => $step['status']];
                        $found[$iri] = [...(is_array($found[$iri] ?? null) ? $found[$iri] : []), $step['to']];
                    }
                }
            }
        }

        return $found;
    }

    /** The entity's RiC-O class, as the relationship graph says it. */
    public static function type(Model $entity): string
    {
        return $entity instanceof Concept ? 'rico:Concept' : (string) EntityKinds::ricClass($entity);
    }

    private function scanned(int $rows): void
    {
        if ($rows > self::SCANNED) {
            $this->stopped = 'edges';
        }
    }

    private function overTime(): bool
    {
        if (microtime(true) > $this->until) {
            $this->stopped = 'seconds';
        }

        return $this->stopped === 'seconds';
    }
}
