<?php

// RelaRiC - each import kept apart as a source, re-importable whole, and the source of each statement (openric/relaric#83,
// an idea from FieldArchive, which has no licence, so no code of it is used). An import already names its source, and
// its keys (import_keys) tie each entry of the source to the entity it became, so importing the same source again
// updates those entities rather than making new ones. Here every name, value, date, identifier and relation an import
// writes is recorded with the import and the source (statement_sources), by the models' own events, so nothing in the
// importers had to learn of it; a statement changed here afterwards is marked so. A record page shows a badge with the
// source of each statement (the Preview module "sources"). A source may be kept read-only: its statements are then
// changed only by importing it again, and an edit here is refused with a reason. The entries of a source that its
// latest import no longer has are listed, for an archivist to decide on; nothing is deleted on their behalf. A value
// removed in the other system is not removed here, as an import never removes a value.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Exchange\Sources;

use App\Audit\AuditLog;
use App\Models\DescriptionValue;
use App\Models\Identifier;
use App\Models\Import;
use App\Models\ImportSource;
use App\Models\Name;
use App\Models\Relation;
use App\Models\RicDate;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Sources
{
    /** The statements whose source is kept. */
    public const STATEMENTS = [Name::class, DescriptionValue::class, RicDate::class, Identifier::class, Relation::class];

    /** Columns that publishing, review and the like change: never an edit of what the statement says. */
    private const WORKFLOW = ['state_id', 'updated_at', 'iri'];

    /** The import writing now, if any. */
    private static ?Import $current = null;

    /** @var array<string, array<string, object>> an entity ("table|id") => its statements' sources ("table|id" => row), read once a request */
    private static array $badges = [];

    /** Run $work as the import's, so every statement it writes is recorded as from the import's source. */
    public static function during(Import $import, callable $work): mixed
    {
        $previous = self::$current;
        self::$current = $import;
        try {
            return $work();
        } finally {
            self::$current = $previous;
        }
    }

    /** Listen to the statements' events (AppServiceProvider). */
    public static function register(): void
    {
        foreach (self::STATEMENTS as $class) {
            $class::created(fn (Model $m) => self::wrote($m));
            $class::updated(fn (Model $m) => self::wrote($m));
            // Never return false from these: it would stop the save silently.
            $class::updating(function (Model $m): void {
                if (array_diff(array_keys($m->getDirty()), self::WORKFLOW) !== []) {
                    self::guard($m);
                }
            });
            $class::deleting(function (Model $m): void {
                self::guard($m);
            });
            $class::deleted(fn (Model $m) => DB::table('statement_sources')->where(['statement_table' => $m->getTable(), 'statement_id' => $m->getKey()])->delete());
        }
    }

    /** The entity a statement is about: its subject, or a relation's source. @return array{0: string, 1: string} */
    private static function subject(Model $statement): array
    {
        return $statement instanceof Relation ? [$statement->source_table, $statement->source_id] : [(string) $statement->subject_table, (string) $statement->subject_id];
    }

    private static function wrote(Model $statement): void
    {
        $where = ['statement_table' => $statement->getTable(), 'statement_id' => $statement->getKey()];
        if ($import = self::$current) {
            [$table, $id] = self::subject($statement);
            DB::table('statement_sources')->upsert([$where + ['id' => (string) Str::uuid7(), 'institution_id' => $import->institution_id, 'subject_table' => $table, 'subject_id' => $id,
                'import_id' => $import->id, 'source' => $import->source, 'changed_here_at' => null, 'created_at' => now(), 'updated_at' => now()]],
                ['statement_table', 'statement_id'], ['subject_table', 'subject_id', 'import_id', 'source', 'changed_here_at', 'updated_at']);
        } elseif (array_diff(array_keys($statement->getChanges()), self::WORKFLOW) !== []) {
            DB::table('statement_sources')->where($where)->whereNull('changed_here_at')->update(['changed_here_at' => now(), 'updated_at' => now()]);
        }
        self::$badges = [];
    }

    /** A statement from a source kept read-only is changed only by importing the source again; publishing it or reviewing it is not a change. */
    private static function guard(Model $statement): void
    {
        if (self::$current !== null || ! Modules::on('sources')) {
            return;
        }
        $row = DB::table('statement_sources')->where(['statement_table' => $statement->getTable(), 'statement_id' => $statement->getKey()])->first();
        if ($row && ImportSource::where(['institution_id' => $row->institution_id, 'name' => $row->source, 'read_only' => true])->exists()) {
            throw new SourceReadOnly(__('This comes from :source, which is kept read-only here: change it in the other system and import the source again.', ['source' => $row->source]));
        }
    }

    /** The source of a statement about the entity, or null when no import wrote it. */
    public static function badge(Model $statement, Model $entity): ?object
    {
        $key = $entity->getTable().'|'.$entity->getKey();
        self::$badges[$key] ??= DB::table('statement_sources')->where(fn ($q) => $q->where(['subject_table' => $entity->getTable(), 'subject_id' => $entity->getKey()])
            ->orWhere(fn ($q) => $q->where('statement_table', 'relations')->whereIn('statement_id', Relation::where(['target_table' => $entity->getTable(), 'target_id' => $entity->getKey()])->select('id'))))
            ->leftJoin('imports', 'imports.id', '=', 'statement_sources.import_id')
            ->select('statement_sources.*', 'imports.committed_at', 'imports.file_name')->get()->keyBy(fn ($r) => $r->statement_table.'|'.$r->statement_id)->all();

        return self::$badges[$key][$statement->getTable().'|'.$statement->getKey()] ?? null;
    }

    /**
     * The institution's sources: every name its committed imports used, each made a row the first time it is listed, with
     * its imports, entries and statements counted.
     *
     * @return Collection<int, ImportSource>
     */
    public function all(string $institutionId): Collection
    {
        $names = Import::where('institution_id', $institutionId)->whereNotNull('committed_at')->distinct()->pluck('source');
        foreach ($names as $name) {
            ImportSource::firstOrCreate(['institution_id' => $institutionId, 'name' => $name]);
        }

        return ImportSource::where('institution_id', $institutionId)->orderBy('name')->get()->each(fn (ImportSource $s) => $s->setAttribute('counts', $this->counts($s)));
    }

    /** @return array{imports: int, entries: int, statements: int, changed: int, gone: int} */
    public function counts(ImportSource $source): array
    {
        $statements = DB::table('statement_sources')->where(['institution_id' => $source->institution_id, 'source' => $source->name]);

        return ['imports' => $this->imports($source)->count(), 'entries' => DB::table('import_keys')->where(['institution_id' => $source->institution_id, 'source' => $source->name])->count(),
            'statements' => (clone $statements)->count(), 'changed' => (clone $statements)->whereNotNull('changed_here_at')->count(), 'gone' => $this->gone($source)->count()];
    }

    /** The source's committed imports, the latest first. */
    public function imports(ImportSource $source)
    {
        return Import::where(['institution_id' => $source->institution_id, 'source' => $source->name])->whereNotNull('committed_at')
            // Two imports committed in the same second (as in a fast test) are told apart by their time-ordered ids.
            ->latest('committed_at')->latest('id');
    }

    /**
     * The entries the source's latest import no longer had: taken out in the other system, or refused by that import.
     *
     * @return Collection<int, object{subject_table: string, subject_id: string, key: string, import_id: string}>
     */
    public function gone(ImportSource $source): Collection
    {
        $latest = $this->imports($source)->value('id');

        return $latest === null ? collect() : DB::table('import_keys')->where(['institution_id' => $source->institution_id, 'source' => $source->name])
            ->where('import_id', '!=', $latest)->orderBy('key')->get(['subject_table', 'subject_id', 'key', 'import_id']);
    }

    public function setReadOnly(ImportSource $source, bool $readOnly, User $actor): void
    {
        DB::transaction(fn () => AuditLog::actingAs($actor, fn () => $source->update(['read_only' => $readOnly, 'changed_by_id' => $actor->id])));
    }

    /** Forget what was read in this request; for tests. */
    public static function flush(): void
    {
        self::$badges = [];
    }
}
