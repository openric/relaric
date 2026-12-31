<?php

// RelaRiC - each import kept apart as a source, re-importable whole, and the source of each statement (openric/relaric#83,
// an idea from FieldArchive, which has no licence, so no code of it is used): an institution's sources, named as its
// imports name them, each perhaps kept read-only here so it is changed only in the other system and imported again;
// and, for each name, value, date, identifier and relation an import wrote, the import and source it came from, and
// when it was changed here afterwards.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_sources', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->text('name');
            $t->boolean('read_only')->default(false);
            $t->foreignUuid('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->unique(['institution_id', 'name']);
        });
        Schema::create('statement_sources', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->string('statement_table', 64);
            $t->uuid('statement_id');
            // The entity the statement is about: its subject, or a relation's source.
            $t->string('subject_table', 64);
            $t->uuid('subject_id');
            $t->foreignUuid('import_id')->constrained('imports')->cascadeOnDelete();
            $t->text('source');
            $t->timestampTz('changed_here_at')->nullable();
            $t->timestampsTz();
            $t->unique(['statement_table', 'statement_id']);
            $t->index(['subject_table', 'subject_id']);
            $t->index(['institution_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_sources');
        Schema::dropIfExists('import_sources');
    }
};
