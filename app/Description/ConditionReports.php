<?php

// OpenRiC Workspace - condition reports: made, corrected and removed, with the damage found and photographs; and what is due for a check or at risk (after Heratio's ConditionReportService at 72d7fc6d4; openric/workspace#20, ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Description;

use App\Audit\AuditLog;
use App\Files\FileStore;
use App\Models\Concept;
use App\Models\ConditionDamage;
use App\Models\ConditionPhoto;
use App\Models\ConditionReport;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Support\Vocab;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ConditionReports
{
    public const TEXTS = ['summary', 'recommendations', 'environment_notes', 'handling_notes', 'display_notes', 'storage_notes'];

    /** The grades that put a record at risk (condition-grade). */
    public const AT_RISK = ['poor', 'unacceptable'];

    public const WITH = ['context.labels', 'grade.labels', 'priority.labels', 'instantiation.names.nameType'];

    public function __construct(private FileStore $store) {}

    /** The reports on a unit and its instantiations, the latest examination first. */
    public function of(RecordResource $record): Collection
    {
        return ConditionReport::where('record_resource_id', $record->id)->whereNull('deleted_at')->with(self::WITH)->orderByDesc('examined_on')->orderByDesc('created_at')->get();
    }

    /**
     * Keep a report, or correct one; the audit log keeps what it said before.
     *
     * @param  array<string, ?string>  $fields
     */
    public function save(RecordResource $record, ?ConditionReport $report, array $fields, User $actor): ConditionReport
    {
        $text = fn (string $key) => ($v = trim((string) ($fields[$key] ?? ''))) === '' ? null : $v;
        $examined = $this->day($text('examined_on')) ?? throw new InvalidArgumentException(__('give the date of the examination'));
        if ($examined > CarbonImmutable::now(config('workspace.timezone'))->toDateString()) {
            throw new InvalidArgumentException(__('an examination cannot be dated in the future'));
        }
        $next = $this->day($text('next_check_on'));
        if ($next !== null && $next <= $examined) {
            throw new InvalidArgumentException(__('the next check comes after the examination'));
        }
        if ($text('instantiation') !== null && $text('instantiation') !== $report?->instantiation_id && $record->instantiations()->whereNull('deleted_at')->whereKey($text('instantiation'))->doesntExist()) {
            throw new InvalidArgumentException(__('the instantiation is one of this record\'s'));
        }
        $values = ['instantiation_id' => $text('instantiation'), 'examined_on' => $examined, 'examiner' => $text('examiner') ?? throw new InvalidArgumentException(__('say who examined it')),
            'context_id' => $this->term('condition-context', $text('context') ?? 'routine'), 'grade_id' => $this->term('condition-grade', $text('grade') ?? throw new InvalidArgumentException(__('choose its condition'))),
            'priority_id' => $this->term('condition-priority', $text('priority') ?? 'normal'), 'next_check_on' => $next, ...collect(self::TEXTS)->mapWithKeys(fn ($t) => [$t => $text($t)])->all()];

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($record, $report, $values, $actor) {
            if ($report) {
                $report->update($values);

                return $report;
            }
            $id = (string) Str::uuid7();
            $report = new ConditionReport([...$values, 'institution_id' => $record->institution_id, 'record_resource_id' => $record->id, 'entered_by_id' => $actor->id,
                'iri' => Institution::findOrFail($record->institution_id)->base_iri.'/'.ConditionReport::IRI_SEGMENT.'/'.$id]);
            $report->id = $id;
            $report->save();

            return $report;
        }));
    }

    public function remove(ConditionReport $report, User $actor): void
    {
        DB::transaction(fn () => AuditLog::actingAs($actor, fn () => $report->update(['deleted_at' => now()])));
    }

    /** @param  array<string, mixed>  $fields */
    public function addDamage(ConditionReport $report, array $fields, User $actor): ConditionDamage
    {
        $text = fn (string $key) => ($v = trim((string) ($fields[$key] ?? ''))) === '' ? null : $v;

        return DB::transaction(fn () => AuditLog::actingAs($actor, fn () => ConditionDamage::create(['condition_report_id' => $report->id, 'type_id' => $this->term('damage-type', (string) $text('type')),
            'severity_id' => $this->term('damage-severity', $text('severity') ?? 'minor'), 'location' => $text('location'), 'dimensions' => $text('dimensions'), 'description' => $text('description'),
            'treatment_required' => (bool) ($fields['treatment_required'] ?? false), 'treatment_notes' => $text('treatment_notes')])));
    }

    public function addPhoto(ConditionReport $report, string $path, string $originalName, string $type, string $caption, User $actor): ConditionPhoto
    {
        $type = $this->term('condition-photo-type', $type);
        if (trim($caption) === '') {
            throw new InvalidArgumentException(__('say what the photograph shows'));
        }
        $file = $this->store->ingest($report->institution_id, $path);
        if (! str_starts_with((string) $file['mime_type'], 'image/')) {
            throw new InvalidArgumentException(__('a photograph is a picture file'));
        }

        return DB::transaction(fn () => AuditLog::actingAs($actor, fn () => ConditionPhoto::create(['condition_report_id' => $report->id, 'type_id' => $type, 'caption' => trim($caption),
            'original_name' => mb_substr($originalName, 0, 255), 'storage_path' => $file['storage_path'], 'mime_type' => $file['mime_type'], 'size_bytes' => $file['size_bytes'], 'sha256' => $file['sha256'],
            'scanned_with' => $file['scanned_with'] ?? null, 'scanned_at' => $file['scanned_at'] ?? null, 'uploaded_by_id' => $actor->id])));
    }

    /** Damage or a photograph entered by mistake. A photograph's file stays: the store keeps it by its checksum, and something else may hold the same one. */
    public function removePart(ConditionDamage|ConditionPhoto $part, User $actor): void
    {
        DB::transaction(fn () => AuditLog::actingAs($actor, fn () => $part->delete()));
    }

    /**
     * The last report on each unit and each carrier, of those whose next check is due by a day or whose grade puts them
     * at risk, that the account may change. An earlier report's date no longer counts once there is a later one.
     *
     * @return Collection<int, ConditionReport>
     */
    public function standing(User $user, ?string $dueBy): Collection
    {
        $last = DB::table('condition_reports')->where('institution_id', $user->institution_id)->whereNull('deleted_at')
            ->selectRaw('DISTINCT ON (record_resource_id, instantiation_id) id')->orderBy('record_resource_id')->orderBy('instantiation_id')->orderByDesc('examined_on')->orderByDesc('created_at');

        // ponytail: read whole and checked one by one; page it in SQL when an institution has thousands due at once.
        return ConditionReport::whereIn('id', $last)->whereHas('record', fn ($q) => $q->whereNull('deleted_at'))
            ->when($dueBy !== null, fn ($q) => $q->where('next_check_on', '<=', $dueBy)->orderBy('next_check_on'),
                fn ($q) => $q->whereHas('grade', fn ($q) => $q->whereIn('notation', self::AT_RISK))->orderByDesc('examined_on'))
            ->with([...self::WITH, 'record.names.nameType', 'record.repository'])->orderBy('id')->get()
            ->filter(fn (ConditionReport $r) => $user->may('update', 'description', $r->record) && EntityKinds::readable($user, $r->record))->values();
    }

    private function day(?string $day): ?string
    {
        if ($day === null) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $date && $date->format('Y-m-d') === $day ? $day : throw new InvalidArgumentException(__('give the date as YYYY-MM-DD'));
    }

    private function term(string $vocabulary, string $notation): string
    {
        return Concept::choices(Vocab::BASE.$vocabulary.'/')->where('notation', $notation)->value('id') ?? throw new InvalidArgumentException(__(':value is not in the list', ['value' => $notation]));
    }
}
