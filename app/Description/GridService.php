<?php

// RelaRiC - the grid (roadmap 25c): units of a fonds, of a search or of the clipboard in rows, chosen fields in columns,
// each cell saved through the services, so validation, audit and versions hold, and an edit made meanwhile by someone
// else shown, never overwritten. With it Heratio's bulk edits (heratio#1542): find and replace in a field, set a field,
// rename by a pattern and sort children by identifier, each previewed first and undone without overwriting later edits.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Description;

use App\Access\AccessControl;
use App\Audit\AuditLog;
use App\Clipboard\ClipboardService;
use App\Models\Name;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\EntityKinds;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class GridService
{
    // ponytail: a grid holds at most 500 units, read whole; a larger fonds is worked on a series at a time.
    public const LIMIT = 500;

    public const OPERATIONS = ['replace', 'set', 'rename', 'sort'];

    private const WITH = ['descriptionValues.element', 'names.nameType', 'identifiers.identifierType', 'level'];

    public function __construct(private RecordService $records) {}

    /** The fields a column can show: the local identifier, then every text element a unit keeps (codes have their own form). @return array<string, string> */
    public function fields(): array
    {
        $fields = ['identifier' => __('Identifier')];
        foreach ([Elements::ISAD_G, Elements::OTHER_STANDARDS] as $standard) {
            foreach (Elements::of($standard) as $element) {
                if (Elements::codeKind($element->notation) === null) {
                    $label = $element->labels->firstWhere('language', app()->getLocale()) ?? $element->labels->firstWhere('language', 'en');
                    $fields[$element->notation] ??= (string) ($label?->pref_label ?? $element->notation);
                }
            }
        }

        return $fields;
    }

    /**
     * The units of a scope the account may read, in order: a fonds and everything inside it in the arrangement's order,
     * the clipboard's units as added, or a search as the list searches (titles and identifiers).
     *
     * @return array{0: Collection<int, RecordResource>, 1: bool} the units, and whether there were more than LIMIT
     */
    public function units(User $user, string $scope, ?string $fonds = null, string $query = ''): array
    {
        $ids = match ($scope) {
            'fonds' => $this->inside((string) $fonds),
            'clipboard' => app(ClipboardService::class)->items($user)['records'] ?? [],
            'search' => $this->search($user, $query),
            default => throw new InvalidArgumentException(__('Choose a fonds, a search or the clipboard.')),
        };
        $units = collect();
        foreach (array_chunk($ids, 200) as $chunk) {
            $found = RecordResource::whereIn('id', $chunk)->whereNull('deleted_at')->where('institution_id', $user->institution_id)->with(self::WITH)->get()->keyBy('id');
            foreach ($chunk as $id) {
                if (isset($found[$id]) && EntityKinds::readable($user, $found[$id])) {
                    $units->push($found[$id]);
                    if ($units->count() > self::LIMIT) {
                        return [$units->take(self::LIMIT), true];
                    }
                }
            }
        }

        return [$units, false];
    }

    public function value(RecordResource $unit, string $field, string $language): ?string
    {
        return $field === 'identifier' ? $unit->identifier : $unit->describedIn($field, $language);
    }

    /** The same rights as the edit form: the identifier needs update, a text the right to write in that language. */
    public function mayChange(User $user, RecordResource $unit, string $field, string $language): bool
    {
        return $field === 'identifier' || $field === 'position'
            ? $user->may('update', 'description', $unit)
            : app(AccessControl::class)->allowsLanguage($user, 'description', $unit, $language, $unit->originalLanguage('title'));
    }

    /**
     * Save one cell if it still holds what the grid showed. @return ?string null when saved, else what it holds now
     *
     * @throws InvalidArgumentException when the services refuse the value
     */
    public function save(User $user, RecordResource $unit, string $field, string $language, ?string $was, ?string $value): ?string
    {
        return DB::transaction(function () use ($user, $unit, $field, $language, $was, $value) {
            $unit = RecordResource::whereKey($unit->id)->lockForUpdate()->with(self::WITH)->firstOrFail();
            $now = $this->value($unit, $field, $language);
            if ((string) $now !== (string) $was) {
                return (string) $now;
            }
            $this->write($user, $unit, $field, $language, $value);

            return null;
        });
    }

    /**
     * What an operation would change, row by row. @param array<string, string> $params
     *
     * @return list<array{unit: RecordResource, before: ?string, after: ?string, allowed: bool}>
     */
    public function preview(User $user, Collection $units, string $operation, string $field, string $language, array $params): array
    {
        if ($operation === 'sort') {
            return $this->sortPreview($user, $units);
        }
        $rows = [];
        foreach ($units->values() as $i => $unit) {
            $before = $this->value($unit, $field, $language);
            $after = match ($operation) {
                'replace' => ($params['find'] ?? '') !== '' && str_contains((string) $before, $params['find']) ? str_replace($params['find'], $params['replace'] ?? '', (string) $before) : $before,
                'set' => $params['value'] ?? '',
                'rename' => strtr($params['pattern'] ?? '', ['{value}' => (string) $before, '{identifier}' => (string) $unit->identifier,
                    '{title}' => (string) $unit->described('title', [$language, 'en']), '{n}' => (string) ($i + 1)]),
                default => throw new InvalidArgumentException(__('Choose an operation.')),
            };
            if (trim((string) $after) !== trim((string) $before)) {
                $rows[] = ['unit' => $unit, 'before' => $before, 'after' => trim((string) $after), 'allowed' => $this->mayChange($user, $unit, $field, $language)];
            }
        }

        return $rows;
    }

    /**
     * Carry out what was previewed, row by row, skipping any row whose value changed since the preview ($seen holds the
     * values the preview showed, by unit id) or that the account may not change. One bulk edit, kept for undo.
     *
     * @return array{0: ?string, 1: int, 2: list<string>} the bulk edit's id (none if nothing changed), how many changed, and the titles of rows skipped as changed meanwhile
     */
    public function apply(User $user, Collection $units, string $operation, string $field, string $language, array $params, array $seen): array
    {
        $rows = $this->preview($user, $units, $operation, $field, $language, $params);
        $field = $operation === 'sort' ? 'position' : $field;

        return DB::transaction(fn () => AuditLog::actingAs($user, function () use ($user, $rows, $operation, $field, $language, $params, $seen) {
            $id = (string) Str::uuid();
            $changed = 0;
            $skipped = [];
            foreach ($rows as $row) {
                $unit = $row['unit'];
                if (! $row['allowed']) {
                    continue;
                }
                if (! array_key_exists($unit->id, $seen) || (string) $seen[$unit->id] !== (string) $row['before']) {
                    $skipped[] = (string) $unit->described('title', [$language, 'en']);

                    continue;
                }
                if ($changed === 0) {
                    DB::table('bulk_edits')->insert(['id' => $id, 'institution_id' => $user->institution_id, 'user_id' => $user->id, 'operation' => $operation,
                        'summary' => Str::limit($this->summary($operation, $field, $language, $params), 990), 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->write($user, $unit, $field, $language, $row['after']);
                DB::table('bulk_edit_changes')->insert(['bulk_edit_id' => $id, 'record_resource_id' => $unit->id, 'field' => $field,
                    'language' => $field === 'identifier' || $field === 'position' ? null : $language, 'before' => $row['before'], 'after' => $row['after']]);
                $changed++;
            }

            return [$changed > 0 ? $id : null, $changed, $skipped];
        }));
    }

    /**
     * Undo a bulk edit: each value goes back only if it still holds what the bulk edit put there; one edited since is
     * kept as it is. @return array{0: int, 1: int} values put back, values kept because they were edited since
     */
    public function undo(User $user, string $bulkId): array
    {
        $edit = DB::table('bulk_edits')->where('id', $bulkId)->where('institution_id', $user->institution_id)->first();
        if ($edit === null || $edit->undone_at !== null) {
            throw new InvalidArgumentException(__('That bulk edit has been undone already.'));
        }

        return DB::transaction(fn () => AuditLog::actingAs($user, function () use ($user, $edit) {
            [$back, $kept] = [0, 0];
            foreach (DB::table('bulk_edit_changes')->where('bulk_edit_id', $edit->id)->orderByDesc('id')->get() as $change) {
                $unit = RecordResource::whereKey($change->record_resource_id)->whereNull('deleted_at')->lockForUpdate()->with(self::WITH)->first();
                $language = (string) ($change->language ?? 'en');
                if ($unit === null || ! $this->mayChange($user, $unit, $change->field, $language)) {
                    $kept++;

                    continue;
                }
                $now = $change->field === 'position' ? (string) $unit->position : (string) $this->value($unit, $change->field, $language);
                if ($now !== (string) $change->after) {
                    $kept++;

                    continue;
                }
                $this->write($user, $unit, $change->field, $language, $change->before);
                $back++;
            }
            DB::table('bulk_edits')->where('id', $edit->id)->update(['undone_at' => now(), 'updated_at' => now()]);

            return [$back, $kept];
        }));
    }

    /** @return Collection<int, object> the institution's latest bulk edits */
    public function recent(User $user, int $count = 10): Collection
    {
        return DB::table('bulk_edits as b')->leftJoin('users as u', 'u.id', '=', 'b.user_id')->where('b.institution_id', $user->institution_id)
            ->orderByDesc('b.created_at')->limit($count)->get(['b.id', 'b.summary', 'b.created_at', 'b.undone_at', 'u.name as user_name']);
    }

    private function write(User $user, RecordResource $unit, string $field, string $language, ?string $value): void
    {
        match ($field) {
            'identifier' => $this->records->updateIdentity($unit, $value, $unit->level->iri, $user),
            'position' => AuditLog::actingAs($user, fn () => $unit->update(['position' => (int) $value])),
            default => $this->records->describe($unit, [$field => $value], $language, $user),
        };
        $unit->unsetRelation('identifiers');
    }

    /** Sort children by identifier: for each unit in the grid that has units inside it, all of them in natural order. */
    private function sortPreview(User $user, Collection $units): array
    {
        $rows = [];
        foreach ($units as $parent) {
            $children = RecordResource::where('parent_id', $parent->id)->whereNull('deleted_at')->with(self::WITH)->orderBy('position')->orderBy('id')->get();
            if ($children->count() < 2) {
                continue;
            }
            $allowed = $user->may('update', 'description', $parent) && $children->every(fn ($c) => $user->may('update', 'description', $c));
            $sorted = $children->sort(fn ($a, $b) => strnatcasecmp((string) $a->identifier, (string) $b->identifier) ?: strcmp($a->id, $b->id))->values();
            foreach ($sorted as $i => $child) {
                if ($child->position !== $i) {
                    $rows[] = ['unit' => $child, 'before' => (string) $child->position, 'after' => (string) $i, 'allowed' => $allowed];
                }
            }
        }

        return $rows;
    }

    /** @return list<string> a fonds and every unit inside it, in the arrangement's order */
    private function inside(string $fonds): array
    {
        $rows = collect(DB::select('with recursive t as (select id, parent_id, position from record_resources where id = ? and deleted_at is null
            union all select r.id, r.parent_id, r.position from record_resources r join t on r.parent_id = t.id where r.deleted_at is null)
            select id, parent_id, position from t', [$fonds]));
        $byParent = $rows->groupBy('parent_id')->map(fn ($g) => $g->sortBy([['position', 'asc'], ['id', 'asc']])->pluck('id')->all());
        $order = [];
        $walk = function (string $id) use (&$walk, &$order, $byParent) {
            $order[] = $id;
            foreach ($byParent[$id] ?? [] as $child) {
                $walk($child);
            }
        };
        if ($rows->isNotEmpty()) {
            $walk($fonds);
        }

        return $order;
    }

    /** @return list<string> */
    private function search(User $user, string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%'.addcslashes($query, '%_\\').'%';

        return RecordResource::where('institution_id', $user->institution_id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('id', Name::where('subject_table', 'record_resources')->where('value', 'ilike', $like)->select('subject_id'))
                ->orWhereIn('id', DB::table('identifiers')->where('subject_table', 'record_resources')->where('value', 'ilike', $like)->select('subject_id')))
            ->orderBy('id')->limit(self::LIMIT * 2)->pluck('id')->all();
    }

    private function summary(string $operation, string $field, string $language, array $params): string
    {
        $label = $this->fields()[$field] ?? $field;

        return match ($operation) {
            'replace' => __('Replaced ":find" with ":replace" in :field (:language)', ['find' => $params['find'] ?? '', 'replace' => $params['replace'] ?? '', 'field' => $label, 'language' => $language]),
            'set' => __('Set :field (:language) to ":value"', ['field' => $label, 'language' => $language, 'value' => $params['value'] ?? '']),
            'rename' => __('Renamed :field (:language) by the pattern ":pattern"', ['field' => $label, 'language' => $language, 'pattern' => $params['pattern'] ?? '']),
            default => __('Sorted children by identifier'),
        };
    }
}
