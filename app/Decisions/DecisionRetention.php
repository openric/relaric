<?php

// RelaRiC - keeping decision records for as long as their disposal authority says, and no longer unless held
// (openric/relaric#60, after Heratio's DecisionRetentionService). A record's retention ends its disposal class's period
// after the decision; records managers set the class on the decision system. A legal hold on the request, on every
// request of one person, or on the whole system blocks disposal. Disposing of a record removes its content, keeps its
// hash, and signs the disposal into the chain.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use App\Audit\AuditLog;
use App\Models\DecisionHold;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use App\Models\DecisionSystem;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DecisionRetention
{
    public function __construct(private DecisionCapture $capture) {}

    /**
     * When a record decided at this time may be disposed of, under its system's disposal class; null when it has no class
     * or the class keeps its records for good.
     */
    // ponytail: counted from the decision, whatever trigger the class names. Upgrade path: honour the class's trigger.
    public static function until(DecisionSystem $system, DateTimeInterface $decided): ?string
    {
        $class = $system->disposalClass;
        if ($class === null || ($class->retention_years === null && $class->retention_months === null)) {
            return null;
        }

        return CarbonImmutable::instance($decided)->addYears((int) $class->retention_years)->addMonths((int) $class->retention_months)->toDateString();
    }

    /** @param array{scope: string, request?: ?string, subject_ref?: ?string, system?: ?string, reason: string} $data */
    public function hold(User $by, array $data): DecisionHold
    {
        $reason = trim((string) ($data['reason'] ?? ''));
        $target = match ($data['scope'] ?? '') {
            'request' => ['request_id' => DecisionRequest::where('institution_id', $by->institution_id)->find($data['request'] ?? null)?->id],
            'system' => ['system_id' => DecisionSystem::where('institution_id', $by->institution_id)->find($data['system'] ?? null)?->id],
            'subject' => ['subject_ref' => trim((string) ($data['subject_ref'] ?? '')) ?: null],
            default => [],
        };
        if (array_filter($target) === []) {
            throw ValidationException::withMessages(['scope' => __('Choose what the hold is on: a request, a person\'s requests or a decision system.')]);
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Say why the records are held.')]);
        }

        return AuditLog::actingAs($by, fn () => DecisionHold::create(['institution_id' => $by->institution_id, ...$target, 'reason' => $reason,
            'placed_by_id' => $by->id, 'placed_at' => now()]));
    }

    public function release(User $by, DecisionHold $hold, string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Say why the hold is released.')]);
        }
        AuditLog::actingAs($by, fn () => $hold->update(['released_by_id' => $by->id, 'released_at' => now(), 'release_reason' => trim($reason)]));
    }

    /** The active hold that keeps this request's records, or null. */
    public function holding(DecisionRequest $request): ?DecisionHold
    {
        return DecisionHold::where('institution_id', $request->institution_id)->whereNull('released_at')
            ->where(fn ($q) => $q->where('request_id', $request->id)->orWhere('system_id', $request->system_id)->orWhere('subject_ref', $request->subject_ref))
            ->orderBy('placed_at')->first();
    }

    /** Dispose of a record's content: refused while it is held, before its retention ends, or a second time. */
    public function dispose(User $by, DecisionRecord $record, string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Say why the record is disposed of.')]);
        }
        DB::transaction(function () use ($by, $record, $reason) {
            $record = DecisionRecord::lockForUpdate()->findOrFail($record->id);
            $hold = $this->holding($record->request);
            $refusal = match (true) {
                $hold !== null => __('Disposal refused: the record is under a legal hold (:reason).', ['reason' => $hold->reason]),
                $record->disposed_at !== null => __('This decision record was already disposed of.'),
                $record->retention_until === null || $record->retention_until->isFuture() => __('Disposal refused: the retention period set by the disposal class has not ended.'),
                default => null,
            };
            if ($refusal !== null) {
                throw ValidationException::withMessages(['record' => $refusal]);
            }
            $record->update(['content' => null, 'disposed_at' => now(), 'disposed_by_id' => $by->id, 'disposal_reason' => trim($reason)]);
            $this->capture->append('disposal', $record->institution_id, ['record_uuid' => $record->id, 'content_sha256' => $record->content_sha256,
                'disposal_class_id' => $record->disposal_class_id], $record->request_id, $record->id);
        });
    }
}
