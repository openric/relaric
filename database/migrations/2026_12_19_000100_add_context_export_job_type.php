<?php

// OpenRiC Workspace - the job type of an export of every authority record or activity.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/job-type.ttl')));
    }

    // Concepts are never deleted: a job may refer to one.
    public function down(): void {}
};
