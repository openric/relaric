<?php

// OpenRiC Workspace - a lens's larger run, in the background (ADR 0026), under the read rights of who asked as they stand when it runs.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Jobs;

use App\Discovery\Lens\Lenses;
use App\Models\BackgroundJob;
use App\Models\LensExecution;

class RunLens extends TrackedJob
{
    public function __construct(string $jobId, public string $executionId)
    {
        parent::__construct($jobId);
    }

    protected function run(BackgroundJob $job): array
    {
        // Cancelled, or its lens deleted, while it waited: nothing to do.
        $execution = LensExecution::find($this->executionId);

        return ['status' => $execution ? app(Lenses::class)->execute($execution)->status->notation : 'gone'];
    }
}
