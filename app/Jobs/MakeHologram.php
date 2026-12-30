<?php

// RelaRiC - a hologram export rendered in the background (openric/relaric#69, after Heratio's HologramRenderJob,
// heratio#1859), on the files queue like the turntable.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Jobs;

use App\Files\Holograms;
use App\Models\BackgroundJob;
use App\Models\ModelHologramExport;

class MakeHologram extends TrackedJob
{
    public function __construct(string $jobId, public string $exportId)
    {
        parent::__construct($jobId);
        // A file job: the files worker runs it, without outside network where it is installed (R1 hardening).
        $this->onQueue('files');
    }

    protected function run(BackgroundJob $job): array
    {
        $export = ModelHologramExport::with('exportType', 'user')->findOrFail($this->exportId);
        app(Holograms::class)->render($export);

        return ['made' => basename((string) $export->fresh()->storage_path)];
    }
}
