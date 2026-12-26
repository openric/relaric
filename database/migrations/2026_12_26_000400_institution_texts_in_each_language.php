<?php

// RelaRiC - the institution's own texts in each interface language.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The catalogue's heading, introduction and credits and the footer text were one value each, so a visitor who
// chose Spanish still read them in English (found on the demonstration on 26 December 2026). Each may now have a
// version in each interface language: field => language => text. A language with none shows the value as written.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->jsonb('text_translations')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn('text_translations');
        });
    }
};
