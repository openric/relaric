<?php

// RelaRiC - bulk edits from the grid (roadmap 25c, after Heratio's bulk edits, heratio#1542): each one kept with what it
// changed, value by value, so it can be undone without overwriting what was edited after it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_edits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operation', 32);
            $table->string('summary', 1000);
            $table->timestampTz('undone_at')->nullable();
            $table->timestampsTz();
            $table->index(['institution_id', 'created_at']);
        });
        Schema::create('bulk_edit_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('bulk_edit_id')->constrained('bulk_edits')->cascadeOnDelete();
            $table->foreignUuid('record_resource_id')->constrained('record_resources')->cascadeOnDelete();
            $table->string('field', 64);
            $table->string('language', 35)->nullable();
            $table->text('before')->nullable();
            $table->text('after')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_edit_changes');
        Schema::dropIfExists('bulk_edits');
    }
};
