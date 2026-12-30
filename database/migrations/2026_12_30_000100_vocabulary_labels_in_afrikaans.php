<?php

/*
 * RelaRiC - load the vocabulary labels in Afrikaans into a database that has the vocabularies already. Afrikaans is a
 * full interface language, but its vocabularies had no Afrikaans, so field names (Scope and content, Extent and medium),
 * dates of existence and other labels stayed English on an Afrikaans screen (found by bin/english-on-screens on the
 * demonstration, 30 December 2026). Where lang/af.json has a person's translation of the same English, that is used;
 * the rest are by machine and unreviewed (governance/translations/af-vocabulary-machine.json; bin/vocab-machine-fill).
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
