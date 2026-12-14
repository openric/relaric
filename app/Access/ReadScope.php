<?php

// OpenRiC Workspace - what an account, or the public, may read, as SQL over a list: the same answer, rule by rule, as
// EntityKinds::readable() gives for one entity to an account and ExportView::readable() to the public, so a list can be
// counted, faceted and paged in the database without counting what it may not show.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Taken out of PublicCatalogue (v0.0.146), where it decided for the public only, and extended to accounts: who may change
// a record is not bound by its embargo or community protocol, an embargo's exception may name an account or a role, and a
// classified record opens to who is cleared to it. Whether a name is published, and whether the entity is deleted, stay
// with the caller. ReadScopeTest and PublicCatalogueSqlTest hold the SQL and the checks in PHP to the same answers.

namespace App\Access;

use App\Models\Agent;
use App\Models\Instantiation;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Rights\Clearances;
use App\Rights\CommunityProtocols;
use App\Rights\Embargoes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ReadScope
{
    private const NONE = '00000000-0000-0000-0000-000000000000';

    /** @param  ?User  $user  null: the public */
    public function __construct(private string $institutionId, private ?User $user = null) {}

    /**
     * Narrow a query to the entities of a kind that may be read.
     *
     * @param  class-string<Model>  $class
     * @param  string  $id  the column holding the entity's id
     * @param  string|Expression  $repository  for a record, the column holding its repository's id
     */
    public function narrow(Builder $q, string $class, string $id = 'e.id', string|Expression $repository = 'e.repository_id'): Builder
    {
        $today = CarbonImmutable::now(config('workspace.timezone'))->toDateString();
        $definition = EntityKinds::get(EntityKinds::of(new $class));

        if ($class === Agent::class) {
            $this->unlessMayChange($q, $class, $definition['permission'], $id, $repository, fn (Builder $q) => $q->whereNotIn($id, fn ($q) => $q->from('agents')->select('id')
                ->where('institution_id', $this->institutionId)->where('embargo_until', '>', $today)));
        }
        if ($class === RecordResource::class) {
            $this->unlessMayChange($q, $class, $definition['permission'], $id, $repository, function (Builder $q) use ($id, $today) {
                $this->embargoes($q, $id, $today);
                $this->protocols($q, $id);
            });
            $this->classifications($q, $id);
        }
        if ($definition['readable']) {
            $this->permitted($q, 'read', $definition['permission'], $class, $id, $repository);
        }

        return $q;
    }

    /** A condition that does not bind who may change the entity; it always binds the public. */
    private function unlessMayChange(Builder $q, string $class, string $permission, string $id, string|Expression $repository, callable $condition): void
    {
        if ($this->user === null) {
            $condition($q);

            return;
        }
        $q->where(fn ($q) => $q->where(fn ($q) => $condition($q))->orWhere(fn ($q) => $this->permitted($q, 'update', $permission, $class, $id, $repository)));
    }

    /** No full embargo in force, unless an exception in force opens it to the account, one of its roles or the address. */
    private function embargoes(Builder $q, string $id, string $today): void
    {
        $ip = request()->ip();
        $ip = $ip !== null && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
        $roles = $this->user ? $this->user->roles()->pluck('roles.id')->all() : [];
        // As a set (NOT IN), which PostgreSQL hashes once, rather than a lookup for every record.
        $q->whereNotIn($id, fn ($q) => $q->from('embargoes as m')->join('concepts as t', 't.id', '=', 'm.type_id')->select('m.record_resource_id')
            ->where('m.institution_id', $this->institutionId)->where('t.iri', Embargoes::TYPES.'full')
            ->whereNull('m.lifted_at')->where('m.starts_on', '<=', $today)->where(fn ($q) => $q->whereNull('m.ends_on')->orWhere('m.ends_on', '>=', $today))
            ->when($ip !== null || $this->user !== null, fn ($q) => $q->whereNotExists(fn ($x) => $x->from('embargo_exceptions as x')->whereColumn('x.embargo_id', 'm.id')
                ->where(fn ($w) => $w->whereNull('x.valid_from')->orWhere('x.valid_from', '<=', $today))
                ->where(fn ($w) => $w->whereNull('x.valid_until')->orWhere('x.valid_until', '>=', $today))
                ->where(fn ($w) => $w->when($ip !== null, fn ($w) => $w->orWhere(fn ($w) => $w->whereNotNull('x.ip_from')
                    ->whereRaw('family(x.ip_from) = family(?::inet) AND ?::inet BETWEEN x.ip_from AND COALESCE(x.ip_to, x.ip_from)', [$ip, $ip])))
                    ->when($this->user !== null, fn ($w) => $w->orWhere('x.user_id', $this->user->id)->orWhereIn('x.role_id', $roles))))));
    }

    /**
     * Not classified above level 0, by its own classification, else that of the nearest unit above it that has one, if that
     * one passes to children; or the account is cleared to the level and every compartment, or was granted this record.
     */
    private function classifications(Builder $q, string $id): void
    {
        $open = '';
        $bindings = [$this->institutionId];
        if ($this->user !== null) {
            $open = ' AND (level > ? OR EXISTS (SELECT 1 FROM record_compartments rc WHERE rc.record_resource_id = cl.source AND rc.compartment_id NOT IN
                    (SELECT compartment_id FROM account_compartments WHERE user_id = ? AND (expires_at IS NULL OR expires_at > now()))))
                AND NOT EXISTS (SELECT 1 FROM clearance_grants g WHERE g.record_resource_id = cl.id AND g.user_id = ? AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at > now()))';
            array_push($bindings, app(Clearances::class)->levelOf($this->user)?->level ?? -1, $this->user->id, $this->user->id);
        }
        $q->whereRaw("$id NOT IN (WITH RECURSIVE cl(id, source, level, inherit) AS (
                SELECT rc.record_resource_id, rc.record_resource_id, sl.level, rc.inherit_to_children FROM record_classifications rc
                    JOIN security_levels sl ON sl.id = rc.level_id JOIN record_resources r ON r.id = rc.record_resource_id WHERE r.institution_id = ?
                UNION ALL
                SELECT c.id, cl.source, cl.level, true FROM record_resources c JOIN cl ON c.parent_id = cl.id
                    WHERE cl.inherit AND NOT EXISTS (SELECT 1 FROM record_classifications o WHERE o.record_resource_id = c.id)
            ) SELECT id FROM cl WHERE level > 0$open)", $bindings);
    }

    /** Not withheld by a community protocol: tagged with a withheld term, or labelled with a withholding condition. */
    private function protocols(Builder $q, string $id): void
    {
        $withholding = DB::table('concepts as c')->join('concepts as g', 'g.id', '=', 'c.broader_id')->where('g.iri', CommunityProtocols::CONDITIONS.'withheld')->select('c.id');
        $q->whereNotIn($id, DB::table('relations')->where(['institution_id' => $this->institutionId, 'source_table' => 'record_resources', 'target_table' => 'concepts'])
            ->whereIn('target_id', DB::table('concept_protocols')->where('institution_id', $this->institutionId)->whereIn('access_condition_id', $withholding)->select('concept_id'))
            ->select('source_id'));
        $q->whereNotIn($id, DB::table('community_labels as l')->leftJoin('community_label_conditions as d', 'd.label_id', '=', 'l.label_id')
            ->where(['l.institution_id' => $this->institutionId, 'l.subject_table' => 'record_resources'])
            ->whereIn(DB::raw('COALESCE(l.access_condition_id, d.access_condition_id)'), $withholding)->select('l.subject_id'));
    }

    /**
     * The permission, as SQL over the same rows AccessControl::allows() reads: the nearest scope that says anything
     * decides, at a scope the account's own rows before its roles', and among those a denial wins.
     */
    private function permitted(Builder $ids, string $action, string $permission, string $class, string $id, string|Expression $repository): void
    {
        $rows = app(AccessControl::class)->rows($this->user, $action, $permission, $this->institutionId);
        if ($rows->isEmpty()) {
            $ids->whereRaw('false');

            return;
        }
        // [id => true granted, false denied]
        $says = function (Collection $cells): bool {
            $own = $cells->whereNotNull('user_id');

            return ! ($own->isEmpty() ? $cells : $own)->contains(fn ($c) => ! $c->is_grant);
        };
        $decide = fn (Collection $at, string $key) => $at->groupBy($key)->map($says)->all();
        $subjects = $decide($rows->whereNotNull('subject_id'), 'subject_id');
        $repositories = $decide($rows->whereNull('subject_id')->whereNotNull('repository_id'), 'repository_id');
        $everything = $rows->whereNull('subject_id')->whereNull('repository_id');
        $all = $everything->isEmpty() ? null : $says($everything);
        $granted = fn (array $decided) => array_keys(array_filter($decided));
        $denied = fn (array $decided) => array_keys(array_filter($decided, fn ($g) => ! $g));

        // The repository's scope, then everything: as SQL over a repository id column.
        $fromRepository = function ($q, string|Expression $column) use ($repositories, $all, $granted, $denied) {
            if ($all === true) {
                $q->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $denied($repositories) ?: [self::NONE]));
            } else {
                $q->whereIn($column, $granted($repositories) ?: [self::NONE]);
            }
        };

        if ($class === RecordResource::class || $class === Instantiation::class) {
            if ($subjects === []) {
                $fromRepository($ids, $repository);

                return;
            }
            // The decided units and everything below them, each decided by the nearest decided unit above or at it.
            $tree = 'WITH RECURSIVE down(id, allow) AS (SELECT s.id::uuid, s.allow FROM (VALUES '.implode(', ', array_fill(0, count($subjects), '(?, ?::boolean)')).') AS s(id, allow)
                UNION ALL SELECT c.id, down.allow FROM record_resources c JOIN down ON c.parent_id = down.id WHERE c.id::text NOT IN ('.implode(', ', array_fill(0, count($subjects), '?')).'))';
            $bindings = [...array_merge(...array_map(fn ($id, $g) => [$id, $g ? 'true' : 'false'], array_keys($subjects), $subjects)), ...array_keys($subjects)];
            $ids->where(fn ($q) => $q->whereRaw("$id IN ($tree SELECT id FROM down WHERE allow)", $bindings)
                ->orWhere(fn ($q) => $q->whereRaw("$id NOT IN ($tree SELECT id FROM down)", $bindings)->where(fn ($q) => $fromRepository($q, $repository))));

            return;
        }
        // Any other kind: its own scope, then (a repository) its repository's, then everything.
        $ids->where(fn ($q) => $q->whereIn($id, $granted($subjects) ?: [self::NONE])
            ->orWhere(fn ($q) => $q->whereNotIn($id, array_keys($subjects) ?: [self::NONE])
                ->where(fn ($q) => $class === Repository::class ? $fromRepository($q, $id) : $q->whereRaw($all === true ? 'true' : 'false'))));
    }
}
