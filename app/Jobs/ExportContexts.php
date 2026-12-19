<?php

// OpenRiC Workspace - every authority record as EAC-CPF, or every activity as EAC-F, written in the background.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Jobs;

use App\Exchange\ContextPackage;
use App\Models\BackgroundJob;
use Illuminate\Support\Facades\Storage;

class ExportContexts extends TrackedJob
{
    // ponytail: an hour holds some 30,000 records at a tenth of a second each; more wants relations read in batches.
    public int $timeout = 3600;

    public function __construct(string $jobId, public string $format)
    {
        parent::__construct($jobId);
        $this->onQueue('files');
    }

    protected function run(BackgroundJob $job): array
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('context-exports');
        $path = ContextPackage::path($job);
        // Written beside its place and moved there whole, so a half-written package is never downloaded.
        $count = app(ContextPackage::class)->write($job->user()->firstOrFail(), $this->format, $disk->path($path.'.part'));
        $disk->move($path.'.part', $path);

        return ['format' => $this->format, 'records' => $count, 'bytes' => $disk->size($path)];
    }
}
