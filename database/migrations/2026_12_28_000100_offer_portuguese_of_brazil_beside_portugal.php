<?php

// RelaRiC - offer the Portuguese of Brazil (pt-BR) wherever the Portuguese of Portugal (pt) is offered.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// lang/pt-BR.json arrived on 28 December 2026. An institution offers only the languages it chose
// under Settings, so one that chose Portuguese is given both forms; it can take either away there.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE institutions SET interface_languages = interface_languages || '[\"pt-BR\"]'::jsonb WHERE interface_languages @> '[\"pt\"]'::jsonb AND NOT interface_languages @> '[\"pt-BR\"]'::jsonb");
    }

    public function down(): void
    {
        DB::statement("UPDATE institutions SET interface_languages = interface_languages - 'pt-BR'");
    }
};
