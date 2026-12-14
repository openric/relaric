<?php

// OpenRiC Workspace - what a lens's reader may read, asked of many entities at once (ADR 0026). It decides nothing itself: records are asked of ReadScope and PublicCatalogue in SQL, everything else of ExportView, the checks every page uses. A relation shows as its own page shows it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Access\ReadScope;
use App\Api\PublicCatalogue;
use App\Exchange\ExportView;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\User;
use App\Relations\EntityKinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LensReader
{
    public readonly ExportView $view;

    private ?PublicCatalogue $catalogue;

    /** @param  ?User  $user  null: the public */
    public function __construct(public readonly Institution $institution, public readonly ?User $user = null)
    {
        $this->catalogue = $user === null ? new PublicCatalogue($institution) : null;
        $this->view = $this->catalogue?->view ?? new ExportView($user, true, null, $institution);
    }

    /**
     * Those of the entities the reader may read.
     *
     * @param  list<string>  $ids
     * @return array<string, string> id => IRI
     */
    public function readable(string $table, array $ids): array
    {
        $class = EntityKinds::get((string) EntityKinds::byTable($table))['class'];
        $found = [];
        foreach (array_chunk(array_values(array_unique($ids)), 1000) as $some) {
            $found += match (true) {
                $class !== RecordResource::class => $this->load($table, $some)->filter(fn (Model $e) => $this->view->readable($e))->mapWithKeys(fn (Model $e) => [$e->getKey() => $e->getAttribute('iri')])->all(),
                $this->catalogue !== null => $this->catalogue->query('records')->whereIn('e.id', $some)->toBase()->pluck('e.iri', 'e.id')->all(),
                default => (new ReadScope($this->institution->id, $this->user))->narrow(DB::table('record_resources as e')->where('e.institution_id', $this->institution->id)
                    ->whereNull('e.deleted_at')->whereIn('e.id', $some), RecordResource::class)->pluck('e.iri', 'e.id')->all(),
            };
        }

        return $found;
    }

    /** The entities of a table in the institution, with what their label and class need, by id. */
    public function load(string $table, array $ids): Collection
    {
        $definition = EntityKinds::get((string) EntityKinds::byTable($table));
        $with = [...$definition['with'], ...($definition['label'] === null ? [] : ['names.state']), ...($table === 'record_resources' ? ['level.labels'] : [])];

        return $definition['class']::whereIn('id', $ids)->where('institution_id', $this->institution->id)->with($with)->get()->keyBy('id');
    }

    /**
     * The institution's entities with these IRIs that the reader may read; an IRI it has not, or may not be read, is
     * left out without saying which.
     *
     * @param  list<string>  $iris
     * @return array<string, Model> by IRI, in the order asked
     */
    public function byIri(array $iris): array
    {
        $found = [];
        foreach (EntityKinds::tables() as $table) {
            foreach (array_chunk($iris, 1000) as $some) {
                $ids = DB::table($table)->where('institution_id', $this->institution->id)->whereIn('iri', $some)->pluck('id')->all();
                foreach ($ids === [] ? [] : $this->load($table, array_keys($this->readable($table, $ids))) as $entity) {
                    $found[$entity->getAttribute('iri')] = $entity;
                }
            }
        }

        return array_replace(array_intersect_key(array_flip($iris), $found), $found);
    }

    /**
     * How the relation came to be asserted, and where it stands in review, or null where the reader is not shown it:
     * one proposed or rejected shows only to who may change either end, as on the entity's page; and one only a model
     * asserted is left out with its evidence, where the evidence may not be read.
     *
     * @param  list<Model>  $ends
     * @param  array<string, string>  $evidence  the records given as evidence that may be read, id => IRI
     * @return ?array{kind: string, status: string}
     */
    public function assertion(Relation $relation, array $ends, array $evidence): ?array
    {
        $status = $relation->standing();
        if (! in_array($status, ['accepted', 'disputed'], true)
            && ($this->user === null || ! collect($ends)->contains(fn (Model $e) => $this->user->may('update', EntityKinds::permission($e), $e)))) {
            return null;
        }
        $origins = $relation->currentAssertions()->map(fn ($a) => $a->origin?->notation);
        $kind = match (true) {
            $origins->isEmpty() => 'unknown',
            $origins->every(fn ($o) => $o === 'model') => 'inferred',
            default => 'documented',
        };
        if ($kind === 'inferred' && $relation->evidence->contains(fn ($e) => ! isset($evidence[$e->record_resource_id]))) {
            return null;
        }

        return ['kind' => $kind, 'status' => $status === 'proposed' ? 'unreviewed' : $status];
    }
}
