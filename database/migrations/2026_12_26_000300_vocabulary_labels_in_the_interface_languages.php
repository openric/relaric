<?php

/*
 * RelaRiC - load the vocabulary labels in French, German, Dutch, Spanish and Portuguese into a database that has the
 * vocabularies already. Version 1.8.0 put the interface into those languages but not the vocabularies, so field
 * names, levels of description, statuses and types stayed English on a screen in one of them. The labels are by
 * machine and unreviewed (governance/translations/<lang>-vocabulary-machine.json; bin/vocab-machine-fill).
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (config('workspace.bundled_vocabularies') as $file) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$file")));
        }
    }

    public function down(): void
    {
        // Labels are kept: taking them away would put English back on those screens.
    }
};
