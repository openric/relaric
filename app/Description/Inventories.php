<?php

// OpenRiC Workspace - finding aids kept as evidence (roadmap phase 28f, ADR 0028; OpenRiC CDKR-T11): the finding aid an
// import was read from is a unit of description of its own, its file an instantiation, and what each edition of it says
// of a unit is kept beside the unit's description, so that two that disagree both stay.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Description;

use App\Audit\AuditLog;
use App\Models\Concept;
use App\Models\DescriptionValue;
use App\Models\Import;
use App\Models\InventoryEdition;
use App\Models\InventoryReading;
use App\Models\Name;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Support\Vocab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Inventories
{
    /** @var array<string, Concept> */
    private array $elements = [];

    public function __construct(private RecordService $records, private InstantiationService $instantiations) {}

    /** The finding aid this file is an edition of, if it is kept already: by the identity its header gives, else by the file itself. */
    public function known(Import $import, ?string $headerId): ?RecordResource
    {
        return RecordResource::whereNull('deleted_at')->whereIn('id', InventoryEdition::where('institution_id', $import->institution_id)
            ->where(fn ($q) => $q->where('sha256', hash('sha256', $import->content))->when($headerId !== null, fn ($q) => $q->orWhere('header_id', $headerId)))->select('record_resource_id'))->orderBy('created_at')->first();
    }

    /**
     * Keep an import's file as an edition of its finding aid, made where it is not kept yet; the same file twice is one
     * edition.
     *
     * @param  array{id: ?string, title: ?string, published: ?string}  $header
     */
    public function keep(Import $import, array $header, string $title, User $actor): InventoryEdition
    {
        $record = $this->known($import, $header['id']);
        $sha256 = hash('sha256', $import->content);
        if ($record && ($edition = InventoryEdition::where(['record_resource_id' => $record->id, 'sha256' => $sha256])->first())) {
            return $edition;
        }
        if ($record === null) {
            $record = $this->records->create($actor->institution, Vocab::BASE.'level-of-description/item', $title, $import->language, null, $import->repository ?? $import->parent?->repository, $header['id'], $actor);
            if ($header['published'] !== null) {
                $this->records->describe($record, ['note' => $header['published']], $import->language, $actor);
            }
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'finding-aid');
        try {
            file_put_contents($path, $import->content);
            $instantiation = $this->instantiations->upload($record, $path, $import->file_name, $import->language, null, $sha256, 'online', $actor);
        } finally {
            @unlink($path);
        }

        return InventoryEdition::create(['institution_id' => $import->institution_id, 'record_resource_id' => $record->id, 'import_id' => $import->id, 'instantiation_id' => $instantiation->id,
            'header_id' => $header['id'], 'sha256' => $sha256, 'created_at' => now()]);
    }

    /** Keep what an edition says of a unit. Read again, the same edition says the same. */
    public function read(InventoryEdition $edition, RecordResource $unit, string $notation, string $language, string $value, string $locator): void
    {
        InventoryReading::updateOrCreate(['inventory_edition_id' => $edition->id, 'record_resource_id' => $unit->id, 'element_id' => $this->element($notation)->id, 'language' => $this->language($notation, $language)],
            ['value' => $value, 'locator' => $locator, 'created_at' => now()]);
    }

    /** Is what the unit says now what this finding aid said before, so that a newer edition of it may correct it? */
    public function saidBy(?RecordResource $inventory, RecordResource $unit, string $notation, string $language, string $value): bool
    {
        return $inventory !== null && InventoryReading::where(['record_resource_id' => $unit->id, 'element_id' => $this->element($notation)->id, 'language' => $this->language($notation, $language), 'value' => $value])
            ->whereHas('edition', fn ($q) => $q->where('record_resource_id', $inventory->id))->exists();
    }

    /** Has this finding aid spoken of the unit before? */
    public function describes(?RecordResource $inventory, RecordResource $unit): bool
    {
        return $inventory !== null && InventoryReading::where('record_resource_id', $unit->id)->whereHas('edition', fn ($q) => $q->where('record_resource_id', $inventory->id))->exists();
    }

    /** What the unit's own description says now. */
    public function current(RecordResource $unit, string $notation, string $language): ?string
    {
        $where = ['subject_table' => 'record_resources', 'subject_id' => $unit->id, 'language' => $this->language($notation, $language)];

        return ($type = Elements::nameType($notation))
            ? Name::where($where)->whereHas('nameType', fn ($q) => $q->where('iri', Vocab::NAME_TYPES.$type))->value('value')
            : DescriptionValue::where($where)->where('element_id', $this->element($notation)->id)->value('value');
    }

    /**
     * The finding aids that speak of a unit and that the reader may read, and what the newest edition of each says that
     * the unit's description does not.
     *
     * @return array{inventories: Collection<string, RecordResource>, differ: Collection<int, InventoryReading>}
     */
    public function of(RecordResource $unit, User $user): array
    {
        $readings = InventoryReading::where('record_resource_id', $unit->id)->whereHas('edition.record', fn ($q) => $q->whereNull('deleted_at'))->with('edition.record', 'element.labels')->get()
            ->filter(fn (InventoryReading $r) => EntityKinds::readable($user, $r->edition->record));
        $newest = $readings->sortByDesc(fn ($r) => $r->edition->created_at->format('U.u').$r->edition->id)->unique(fn ($r) => $r->edition->record_resource_id.$r->element_id.$r->language);

        return ['inventories' => $readings->map(fn ($r) => $r->edition->record)->keyBy('id'),
            'differ' => $newest->filter(fn ($r) => $this->current($unit, (string) $r->element->notation, $r->language) !== $r->value)->sortBy('element.notation')->values()];
    }

    /** Take what a finding aid says as the unit's own, a draft until published; what the unit said is in the audit log. */
    public function take(InventoryReading $reading, User $actor): void
    {
        $this->records->describe($reading->unit, [(string) $reading->element->notation => $reading->value], $reading->language, $actor);
    }

    /** An import undone: its editions go with what they said, and a finding aid left with no edition is deleted. */
    public function undo(Import $import, User $actor): void
    {
        $reason = __('Import :file undone', ['file' => $import->file_name]);
        foreach (InventoryEdition::where('import_id', $import->id)->with('record', 'instantiation')->get() as $edition) {
            DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($edition, $actor, $reason) {
                $deletion = app(EntityDeletion::class);
                $edition->delete();
                if ($edition->instantiation && $edition->instantiation->deleted_at === null) {
                    $deletion->delete($edition->instantiation, $actor, $reason);
                }
                if ($edition->record->deleted_at === null && InventoryEdition::where('record_resource_id', $edition->record_resource_id)->doesntExist()) {
                    $deletion->delete($edition->record, $actor, $reason);
                }
            }));
        }
    }

    private function element(string $notation): Concept
    {
        return $this->elements[$notation] ??= Concept::where('iri', Vocab::element($notation))->firstOrFail();
    }

    /** A code element is in no language, as DescriptionService keeps it. */
    private function language(string $notation, string $language): string
    {
        return Elements::codeKind($notation) ? 'zxx' : $language;
    }
}
