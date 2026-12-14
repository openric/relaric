<?php

// OpenRiC Workspace - the institution's own terms for the scan for personal information (Heratio's custom terms setting).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->text('privacy_terms')->nullable());
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('privacy_terms'));
    }
};
