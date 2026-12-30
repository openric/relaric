<?php

// RelaRiC - the queued depth maps of an institution made in the background (openric/relaric#67, after Heratio's
// GenerateDepthMapJob, heratio#1857). On the default queue: it calls the AI gateway, which the files worker may not reach.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Jobs;

use App\Ai\DepthMaps;
use App\Models\BackgroundJob;
use App\Models\Institution;

class MakeDepthMaps extends TrackedJob
{
    public function __construct(string $jobId, public string $institutionId, public ?string $batch = null)
    {
        parent::__construct($jobId);
    }

    protected function run(BackgroundJob $job): array
    {
        return app(DepthMaps::class)->process(Institution::findOrFail($this->institutionId), (int) config('workspace.depth.batch_limit'), $this->batch);
    }
}
