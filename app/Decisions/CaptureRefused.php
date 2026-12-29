<?php

// RelaRiC - a capture refused, with the HTTP status the capture API answers (openric/relaric#60, after Heratio's).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use RuntimeException;

final class CaptureRefused extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
