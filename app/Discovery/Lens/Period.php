<?php

// OpenRiC Workspace - is this in the period a lens asks about? Yes, no, or not known (ADR 0029; OpenRiC CDKR Document 02, section 3.1). It compares the first and last day a recorded date can mean, invents neither, and answers null where the catalogue does not say enough.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Description\Edtf;
use App\Models\Activity;
use App\Models\Agent;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class Period
{
    /** A date role => the entities that have it, the dates that state it whole, and those that state where it starts and ends. */
    private const ROLES = [
        'creation' => ['of' => [RecordResource::class], 'whole' => ['creation'], 'starts' => [], 'ends' => []],
        'accumulation' => ['of' => [RecordResource::class], 'whole' => ['accumulation'], 'starts' => [], 'ends' => []],
        'existence' => ['of' => [Agent::class, Repository::class, Activity::class, Rule::class], 'whole' => ['existence'], 'starts' => ['birth', 'beginning'], 'ends' => ['death', 'end']],
        'assertion-validity' => ['of' => [Relation::class], 'whole' => ['relation'], 'starts' => ['beginning'], 'ends' => ['end']],
    ];

    private ?string $from;

    private ?string $to;

    /** @param  array{role: string, mode: string, unknown: string, from?: string, to?: string}  $condition */
    public function __construct(public readonly array $condition)
    {
        $this->from = isset($condition['from']) ? Edtf::bounds($condition['from'])[0] : null;
        $this->to = isset($condition['to']) ? Edtf::bounds($condition['to'])[1] : null;
    }

    /** Does the condition ask anything of this kind of thing? */
    public function concerns(Model $thing): bool
    {
        return in_array($thing::class, self::ROLES[$this->condition['role']]['of'], true);
    }

    /** Whether it is in the period: true, false, or null where that cannot be told. */
    public function holds(Model $thing): ?bool
    {
        $answers = array_map(fn (array $span) => $this->compare(...$span), $this->spans($thing->dates));
        if ($answers === []) {
            return null;
        }
        // Of several dates, one in the period is enough to overlap it; to lie wholly in it, all must.
        $decides = $this->condition['mode'] === 'overlap';

        return match (true) {
            in_array($decides, $answers, true) => $decides,
            in_array(null, $answers, true) => null,
            default => ! $decides,
        };
    }

    /** @return list<array{0: ?string, 1: ?string}> the first and last day each date can mean, null where it is open or not recorded */
    private function spans(Collection $dates): array
    {
        $role = self::ROLES[$this->condition['role']];
        $day = fn ($date) => $date?->format('Y-m-d');
        $of = fn (array $properties) => $dates->filter(fn ($d) => in_array($d->property->notation, $properties, true));
        if (($whole = $of($role['whole']))->isNotEmpty()) {
            return $whole->map(fn ($d) => [$day($d->earliest), $day($d->latest)])->values()->all();
        }
        [$start, $end] = [$of($role['starts'])->first(), $of($role['ends'])->first()];

        return $start || $end ? [[$day($start?->earliest), $day($end?->latest)]] : [];
    }

    private function compare(?string $first, ?string $last): ?bool
    {
        [$from, $to] = [$this->from, $this->to];
        // Wholly before it or after it, whatever the missing end is.
        if (($last !== null && $from !== null && $last < $from) || ($first !== null && $to !== null && $first > $to)) {
            return false;
        }
        if ($this->condition['mode'] === 'overlap') {
            // Either end lying in it settles it, though the other is not known.
            foreach (array_filter([$first, $last]) as $day) {
                if (($from === null || $day >= $from) && ($to === null || $day <= $to)) {
                    return true;
                }
            }

            return ($from === null || $last !== null) && ($to === null || $first !== null) ? true : null;
        }
        if (($first !== null && $from !== null && $first < $from) || ($last !== null && $to !== null && $last > $to)) {
            return false;
        }

        return ($from === null || $first !== null) && ($to === null || $last !== null) ? true : null;
    }
}
