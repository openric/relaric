<?php

// RelaRiC - an IRI key is looked up from any source (#65), so import_keys is indexed by institution, table and key.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_keys', fn (Blueprint $table) => $table->index(['institution_id', 'subject_table', 'key']));
    }

    public function down(): void
    {
        Schema::table('import_keys', fn (Blueprint $table) => $table->dropIndex(['institution_id', 'subject_table', 'key']));
    }
};
