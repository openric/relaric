<?php

// RelaRiC - a native reader's confirmation that a machine translation of the interface reads correctly as it stands
// (openric/relaric#37). A correction is the institution's own wording (interface_strings); a confirmation is kept here,
// with the string it confirmed, so a later change of the shipped string makes it unreviewed again.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interface_string_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('locale', 35);
            $table->text('key');
            $table->text('confirmed');
            $table->foreignUuid('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at');
            $table->unique(['institution_id', 'locale', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interface_string_reviews');
    }
};
