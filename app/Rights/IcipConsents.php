<?php

// OpenRiC Workspace - a community's consent to a record, for Indigenous cultural and intellectual property, and what
// follows when it ends, after Heratio's icip_consent and ahg:icip-check-expiry (openric/workspace#19).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The consent recorded last decides for its record. Once it has ended by its date, or if it was refused or withdrawn,
// the record is put under a full embargo with the reason "community consent ended", which withholds it from the public
// as every embargo does; recording a consent that stands again lifts that embargo. Heratio flips the consent to expired
// and inserts an icip_access_restriction row in a daily run; here the embargo is set up when the consent is recorded,
// to begin the day after the consent ends, so nothing has to run for the record to be withheld on time. The daily run
// (process) only tells people: a warning before the end, and a notice once it has ended, to whoever recorded the
// consent, else to who may administer the institution, as embargo notices go.

namespace App\Rights;

use App\Audit\AuditLog;
use App\Mail\IcipConsentMail;
use App\Mail\Outbox;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\Embargo;
use App\Models\IcipConsent;
use App\Models\RecordResource;
use App\Models\User;
use App\Support\Vocab;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IcipConsents
{
    public const STATUSES = Vocab::BASE.'icip-consent-status/';

    /** How many days before a consent ends its warning goes, as Heratio's --days default. */
    public const WARN_DAYS = 90;

    public function __construct(private Embargoes $embargoes) {}

    /** @return Collection<int, IcipConsent> the record's consents, the one that decides first */
    public function of(RecordResource $record): Collection
    {
        return IcipConsent::where('record_resource_id', $record->id)->with('community', 'status', 'recordedBy')->orderByDesc('recorded_at')->get();
    }

    public function record(RecordResource $record, array $data, User $actor, ?IcipConsent $consent = null): IcipConsent
    {
        $fields = $this->fields($record, $data);
        if ($consent && (($fields['ends_on'] ?? null) !== $consent->ends_on?->toDateString())) {
            // A new end needs a new warning and a new notice.
            $fields += ['warned_on' => null, 'ended_notice_at' => null];
        }

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($record, $fields, $actor, $consent) {
            $consent = $consent ? tap($consent)->update($fields)
                : IcipConsent::create($fields + ['institution_id' => $record->institution_id, 'record_resource_id' => $record->id, 'recorded_by_id' => $actor->id]);
            $this->sync($record, $actor);

            return $consent;
        }));
    }

    public function remove(IcipConsent $consent, User $actor): void
    {
        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($consent, $actor) {
            $record = $consent->record;
            $consent->delete();
            $this->sync($record, $actor);
        }));
    }

    /** The day from which the record is withheld, by the consent that decides; null when it stands. */
    public function withheldFrom(RecordResource $record, ?CarbonImmutable $today = null): ?string
    {
        $today ??= CarbonImmutable::now(config('workspace.timezone'));
        $consent = $this->of($record)->first();
        if (! $consent) {
            return null;
        }
        if ($consent->status->notation !== 'granted') {
            return $today->toDateString();
        }

        return $consent->ends_on?->addDay()->toDateString();
    }

    /** Put the record under the consent embargo from the day the consent no longer stands, or lift it when it stands. */
    public function sync(RecordResource $record, User $actor): void
    {
        $from = $this->withheldFrom($record);
        $embargo = Embargo::where(['record_resource_id' => $record->id, 'reason_id' => Concept::where('iri', Embargoes::REASONS.'community-consent')->value('id')])
            ->whereNull('lifted_at')->first();
        if ($from === null) {
            $embargo && $this->embargoes->lift($embargo, __('Community consent recorded again.'), $actor);

            return;
        }
        $data = ['type' => 'full', 'reason' => 'community-consent', 'starts_on' => $from,
            'note' => __('Put on by the Workspace when the community consent recorded for this record no longer stands. Record a consent that stands to lift it.')];
        $embargo ? $this->embargoes->change($embargo, $data, $actor) : $this->embargoes->impose($record, $data, false, $actor);
    }

    /**
     * Heratio's ahg:icip-check-expiry, without the restricting, which the embargo does: tell who should know of a
     * consent ending within the days given, and of one that has ended. Only the consent that decides for its record.
     *
     * @return array{warned: int, ended: int}
     */
    public function process(int $days = self::WARN_DAYS, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now(config('workspace.timezone')));
        $counts = ['warned' => 0, 'ended' => 0];
        foreach ($this->deciding() as $consent) {
            if ($consent->status->notation !== 'granted' || $consent->ends_on === null) {
                continue;
            }
            if ($consent->ends_on->toDateString() < $today->toDateString()) {
                if ($consent->ended_notice_at === null) {
                    $consent->update(['ended_notice_at' => now()]);
                    $this->tell($consent, 'ended');
                    $counts['ended']++;
                }
            } elseif ($consent->warned_on === null && $consent->ends_on->toDateString() <= $today->addDays($days)->toDateString()) {
                $consent->update(['warned_on' => $today->toDateString()]);
                $this->tell($consent, 'ending');
                $counts['warned']++;
            }
        }

        return $counts;
    }

    /** @return Collection<int, IcipConsent> granted consents that decide for their record and end within the days given, or have ended */
    public function ending(?string $institutionId = null, int $days = self::WARN_DAYS): Collection
    {
        $until = CarbonImmutable::now(config('workspace.timezone'))->addDays($days)->toDateString();

        return $this->deciding($institutionId)->filter(fn (IcipConsent $c) => $c->status->notation === 'granted' && $c->ends_on && $c->ends_on->toDateString() <= $until)
            ->sortBy(fn (IcipConsent $c) => $c->ends_on->toDateString())->values();
    }

    /** @return Collection<int, IcipConsent> the consent recorded last for each record */
    private function deciding(?string $institutionId = null): Collection
    {
        return IcipConsent::when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))->with('record', 'community', 'status', 'recordedBy')
            ->orderByDesc('recorded_at')->get()->unique('record_resource_id')->values();
    }

    private function fields(RecordResource $record, array $data): array
    {
        $community = Agent::where(['id' => $data['community_id'] ?? null, 'institution_id' => $record->institution_id])->first()
            ?? throw new InvalidArgumentException(__('Choose the community, as one of the institution\'s authority records.'));
        $status = Concept::where('iri', self::STATUSES.($data['status'] ?? ''))->value('id') ?? throw new InvalidArgumentException(__('Choose where the consent stands.'));
        $granted = ($data['granted_on'] ?? '') ?: null;
        $ends = ($data['ends_on'] ?? '') ?: null;
        if ($granted && $ends && $ends < $granted) {
            throw new InvalidArgumentException(__('Consent ends on or after the day it was given.'));
        }

        return ['community_id' => $community->id, 'status_id' => $status, 'granted_on' => $granted, 'ends_on' => $ends, 'note' => trim((string) ($data['note'] ?? '')) ?: null];
    }

    private function tell(IcipConsent $consent, string $event): void
    {
        $recipients = $consent->recordedBy && $consent->recordedBy->disabled_at === null ? collect([$consent->recordedBy])
            : User::where('institution_id', $consent->institution_id)->whereNull('disabled_at')->get()->filter(fn (User $u) => $u->hasPermission(Vocab::permission('manage-institution')));
        foreach ($recipients as $to) {
            app(Outbox::class)->send($to, new IcipConsentMail($to, $consent, $event));
        }
    }
}
