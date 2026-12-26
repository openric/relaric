<?php

// RelaRiC - the audit log records refusals: loads the audit action "refuse" into a database installed before it
// existed. A publication a publish gate holds, units an import refuses and a proposal the API refuses now each write
// a signed row (ADR 0031).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/audit-action.ttl')));
    }

    public function down(): void
    {
        // The audit log may already point at the concept, and its rows cannot be changed: it stays.
    }
};
