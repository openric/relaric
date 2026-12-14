<?php

// OpenRiC Workspace - the terms a lens's conditions on time and place are written with, and two more ways to show its result: a timeline and a map (roadmap phase 28g, ADR 0029). The conditions themselves are part of the lens's kept definition.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['lens-date-role', 'lens-date-mode', 'lens-unknown', 'representation-kind'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
    }

    public function down(): void
    {
        // The terms stay: definitions already kept name them.
    }
};
