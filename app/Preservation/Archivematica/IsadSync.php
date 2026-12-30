<?php

// RelaRiC - the ISAD(G) fields of an Archivematica AIP METS filled in on the unit of description its DIP was kept with
// (openric/relaric#81, twin of PSIS's support for the community metaIsadSyncPlugin by Tatiana Canelhas). A DIP brings
// only Dublin Core; the isad.* columns of Archivematica's metadata.csv (MetsParser's 'isad') carry the rest.
// The rules are the plugin's, set in the Archivematica settings: a value that differs is kept or updated, an empty field
// filled or not, a value emptied in Archivematica (present in the dmdSec a metadata reingest replaced, absent from the
// current one) kept or cleared. Nothing is created: a subject, place, genre, name or level RelaRiC does not have goes to
// a list for review (archivematica_pending_terms), and one it has is linked. The unit is described in the language of
// its title. Columns that name the package's own place, files or publication are not synced, as in the plugin.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Preservation\Archivematica;

use App\Audit\AuditLog;
use App\Description\Elements;
use App\Description\RecordService;
use App\Exchange\DescriptionCsv;
use App\Models\Agent;
use App\Models\ArchivematicaLink;
use App\Models\ArchivematicaPendingTerm;
use App\Models\ArchivematicaSettings;
use App\Models\Concept;
use App\Models\DescriptionValue;
use App\Models\Name;
use App\Models\Place;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\User;
use App\Relations\RelationService;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class IsadSync
{
    /** The rules when none is set: the plugin's defaults. */
    public const DEFAULTS = ['different' => 'keep', 'empty' => 'fill', 'emptied' => 'keep'];

    /** Columns that are not synced (the plugin's twelve, and RelaRiC's own extra columns). */
    private const EXCLUDED = ['legacyId', 'parentId', 'qubitParentSlug', 'accessionNumber', 'repository', 'digitalObjectPath', 'digitalObjectURI', 'culture',
        'publicationStatus', 'physicalObjectName', 'physicalObjectLocation', 'physicalObjectType', 'persistentIri', 'parentIri', 'identifier',
        'descriptionIdentifier', 'institutionIdentifier', 'alternativeIdentifiers', 'alternativeIdentifierLabels', 'languageOfDescription',
        'eventDates', 'eventTypes', 'eventStartDates', 'eventEndDates', 'eventActorHistories'];

    /** Access point columns: [kind of lookup, relation type]. Their values are split on | as in AtoM's CSV import. */
    private const POINTS = ['subjectAccessPoints' => ['subject', 'subject'], 'genreAccessPoints' => ['documentary-form-type', 'documentary-form'],
        'placeAccessPoints' => ['place', 'place'], 'nameAccessPoints' => ['agent', 'subject'], 'eventActors' => ['agent', 'creation']];

    public function __construct(private RecordService $records, private RelationService $relations) {}

    /** The rules in force: the settings, then any given for one run (different: update|keep, empty: fill|skip, emptied: clear|keep). */
    public static function rules(array $override = []): array
    {
        $s = ArchivematicaSettings::current();
        $chosen = fn (?string $id, string $fallback) => $id ? basename((string) (Concept::whereKey($id)->value('iri') ?? $fallback)) : $fallback;
        $rules = ['different' => $chosen($s->isad_on_different_id, 'keep'), 'empty' => $chosen($s->isad_on_empty_id, 'fill'), 'emptied' => $chosen($s->isad_on_emptied_id, 'keep')];

        return array_merge($rules, array_intersect_key(array_filter($override), $rules));
    }

    /**
     * Apply the parsed isad.* columns to the unit; what was done is kept on the link and returned:
     * ['filled' => [...], 'updated' => [...], 'cleared' => [...], 'kept' => [...], 'linked' => [...], 'pending' => [...], 'not_kept' => [...]].
     */
    public function apply(RecordResource $unit, array $isad, ArchivematicaLink $link, ?User $actor, array $override = []): array
    {
        $rules = self::rules($override);
        $report = ['rules' => $rules, 'filled' => [], 'updated' => [], 'cleared' => [], 'kept' => [], 'linked' => [], 'pending' => [], 'not_kept' => []];
        $current = $isad['current'] ?? [];
        $previous = $isad['previous'] ?? null;
        if ($current === [] && $previous === null) {
            return $this->keep($link, $report);
        }
        $columns = [];
        foreach (DescriptionCsv::COLUMNS as $column => $notation) {
            if (! in_array($column, self::EXCLUDED, true)) {
                $columns[strtolower((string) preg_replace('/\W/', '_', $column))] = [$column, $notation];
            }
        }
        $language = $unit->originalLanguage('title') ?? 'en';
        $values = [];
        foreach ($columns as $key => [$column, $notation]) {
            $now = $current[$key] ?? null;
            $was = $previous[$key] ?? null;
            if ($now === null && $was === null) {
                // A column not in metadata.csv is never touched.
                continue;
            }
            if (isset(self::POINTS[$column]) || $column === 'levelOfDescription' || $notation === null || str_starts_with((string) $notation, ':')) {
                $now === null || $this->controlled($unit, $link, $column, $now, $actor, $report);

                continue;
            }
            // A repeated free-text column is joined with line breaks; | is kept, as AtoM keeps it in free text.
            $expected = $now === null ? '' : implode("\n", $now);
            $existing = $this->stored($unit, $notation, $language);
            $label = $column;
            $action = match (true) {
                $expected === $existing => null,
                $expected === '' => $rules['emptied'] === 'clear' ? 'cleared' : 'kept',
                $existing === '' => $rules['empty'] === 'fill' ? 'filled' : 'kept',
                default => $rules['different'] === 'update' ? 'updated' : 'kept',
            };
            if ($action === null) {
                continue;
            }
            if ($action === 'kept') {
                $report['kept'][] = $label;

                continue;
            }
            $values[$notation] = [$label, $expected, $action];
        }
        foreach ($values as $notation => [$label, $text, $action]) {
            try {
                $this->records->describe($unit, [$notation => $text], $language, $actor);
                $report[$action][] = $label;
            } catch (Throwable $e) {
                $report['not_kept'][] = $label.': '.$e->getMessage();
            }
        }

        return $this->keep($link, $report);
    }

    /** A level, access point or actor: linked when RelaRiC has exactly one of that name, else kept for review. */
    private function controlled(RecordResource $unit, ArchivematicaLink $link, string $column, array $values, ?User $actor, array &$report): void
    {
        if ($column === 'levelOfDescription') {
            $level = $this->concept('level-of-description', $values[0], $unit->institution_id, true);
            if ($level === null) {
                $this->pending($unit, $link, $column, $values[0], $report);
            } elseif ($level->id !== $unit->level_id) {
                // As in the plugin, a level named in the METS always replaces the unit's.
                AuditLog::actingAs($actor, fn () => $unit->update(['level_id' => $level->id]));
                $report['updated'][] = $column;
            }

            return;
        }
        if (! isset(self::POINTS[$column])) {
            $report['not_kept'][] = $column.': '.__('not synced');

            return;
        }
        [$kind, $relation] = self::POINTS[$column];
        $names = array_values(array_unique(array_filter(array_map('trim', explode('|', implode('|', $values))), 'strlen')));
        foreach ($names as $name) {
            $found = match ($kind) {
                'place' => $this->named(Place::class, 'places', $name, $unit->institution_id),
                'agent' => $this->named(Agent::class, 'agents', $name, $unit->institution_id),
                default => $this->concept($kind, $name, $unit->institution_id),
            };
            if ($found === null) {
                $this->pending($unit, $link, $column, $name, $report);

                continue;
            }
            [$source, $target] = $relation === 'place' ? [$found, $unit] : [$unit, $found];
            if ($this->related($source, $relation, $target)) {
                continue;
            }
            try {
                $this->relations->create($source, $relation, $target, [], $actor, ['origin' => 'import', 'label' => 'Archivematica']);
                $report['linked'][] = $column.': '.$name;
            } catch (Throwable $e) {
                $report['not_kept'][] = $column.': '.$name.': '.$e->getMessage();
            }
        }
    }

    /** What the unit holds for the element in this language, drafts included: the sync reads the description, not a view of it. */
    private function stored(RecordResource $unit, string $notation, string $language): string
    {
        if ($type = Elements::nameType($notation)) {
            return trim((string) $unit->namesOfKind($type)->firstWhere('language', $language)?->value);
        }
        $element = Concept::where('iri', Vocab::element($notation))->value('id');

        return trim((string) DescriptionValue::where(['subject_table' => $unit->getTable(), 'subject_id' => $unit->getKey(), 'element_id' => $element])
            ->where('language', Elements::codeKind($notation) ? 'zxx' : $language)->value('value'));
    }

    /** The one concept with this label in the institution's vocabularies of a kind, or in a bundled scheme (levels). */
    private function concept(string $kind, string $label, string $institutionId, bool $bundled = false): ?Concept
    {
        $query = Concept::whereNull('deprecated_at')->whereHas('labels', fn ($q) => $q->whereRaw('lower(pref_label) = ?', [mb_strtolower($label)]));
        $matches = $bundled
            ? $query->where('iri', 'like', Vocab::BASE.$kind.'/%')->get()
            : $query->where('institution_id', $institutionId)->whereHas('vocabulary.kind', fn ($q) => $q->where('iri', Vocab::BASE.'concept-scheme-kind/'.$kind))->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** The one place or agent whose authorised name this is, or null. */
    private function named(string $class, string $table, string $name, string $institutionId): ?Model
    {
        $ids = Name::where('subject_table', $table)->whereRaw('lower(value) = ?', [mb_strtolower($name)])
            ->whereHas('nameType', fn ($q) => $q->where('iri', Vocab::NAME_TYPES.'authorised'))->select('subject_id');
        $matches = $class::where('institution_id', $institutionId)->whereNull('deleted_at')->whereNull('merged_into_id')->whereIn('id', $ids)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function related(Model $source, string $type, Model $target): bool
    {
        return Relation::where(['source_table' => $source->getTable(), 'source_id' => $source->getKey(), 'target_table' => $target->getTable(), 'target_id' => $target->getKey()])
            ->whereHas('relationType', fn ($q) => $q->where('iri', Vocab::BASE.'relation-type/'.$type))->exists();
    }

    private function pending(RecordResource $unit, ArchivematicaLink $link, string $field, string $value, array &$report): void
    {
        ArchivematicaPendingTerm::firstOrCreate(['archivematica_link_id' => $link->id, 'field' => $field, 'value' => mb_substr($value, 0, 1000)],
            ['institution_id' => $unit->institution_id, 'record_resource_id' => $unit->id]);
        $report['pending'][] = $field.': '.$value;
    }

    private function keep(ArchivematicaLink $link, array $report): array
    {
        $link->update(['isad_report' => [...$report, 'at' => now()->toIso8601String()]]);

        return $report;
    }
}
