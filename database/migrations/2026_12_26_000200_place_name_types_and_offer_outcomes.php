<?php

/*
 * RelaRiC - load the new concepts of roadmap 2.0 #56 and #58 into a database that has the vocabularies already:
 * official, local, colonial and Indigenous forms of name, and the referred and withdrawn outcomes of an offer.
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['name-type', 'intake-status', 'timeline-event'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/{$vocabulary}.ttl")));
        }
    }

    public function down(): void
    {
        // Concepts are kept: a value may already point to one.
    }
};
