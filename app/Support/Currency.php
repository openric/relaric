<?php

// RelaRiC - the currency an amount is in: the one given with it, else the institution's own (Settings). No country's
// currency is assumed: with neither, an amount is refused until its currency is chosen.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Support;

use App\Models\Concept;
use App\Models\Institution;
use App\Vocabulary\Dropdowns;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class Currency
{
    /** The institution's currency, as an ISO 4217 code; null while it has not chosen one. */
    public static function default(?string $institutionId = null): ?string
    {
        $institutionId ??= Dropdowns::current();

        return $institutionId === null ? null : Institution::whereKey($institutionId)->value('currency');
    }

    /** The currency of an amount: null only where there is no amount and no currency either. */
    public static function of(mixed $given, bool $hasAmount, ?string $institutionId = null): ?string
    {
        $code = strtoupper(trim((string) $given)) ?: self::default($institutionId);
        $code === null && $hasAmount && throw new InvalidArgumentException(__('choose the currency of the amount'));
        $code === null || preg_match('/^[A-Z]{3}$/', $code) || throw new InvalidArgumentException(__('give the currency as a three-letter ISO 4217 code, such as EUR'));

        return $code;
    }

    /** @return Collection<int, Concept> the currencies a form offers */
    public static function choices(): Collection
    {
        return Concept::choices(Vocab::BASE.'currency/')->with('labels')->get();
    }
}
