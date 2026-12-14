<?php

// OpenRiC Workspace - why a lens could not be kept, run or shown: a stable code (OpenRiC CDKR Document 02, section 10) and a message that names nothing withheld (ADR 0026).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use RuntimeException;

class LensError extends RuntimeException
{
    public const INVALID = 'INVALID_DEFINITION';

    public const UNSUPPORTED = 'UNSUPPORTED_CAPABILITY';

    public const NOT_AVAILABLE = 'NOT_AVAILABLE';

    public const CONFLICT = 'REVISION_CONFLICT';

    public const POLICY_CHANGED = 'POLICY_CHANGED';

    public const FAILED = 'SOURCE_UNAVAILABLE';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
