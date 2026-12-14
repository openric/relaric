<?php

// OpenRiC Workspace - a lens's result frozen to be cited (roadmap phase 28h, ADR 0027): its manifest, definition and
// checksum as they were, under an IRI of its own. It outlives the lens, its runs and the account that froze it. What was
// frozen never changes; who may see it can widen, and it can be withdrawn, once, with a reason.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lens_editions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->text('iri')->unique();
            $table->foreignUuid('lens_definition_id')->nullable()->constrained('lens_definitions')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('purpose_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('sharing_id')->constrained('concepts')->restrictOnDelete();
            $table->text('title');
            // Who is cited as having made it.
            $table->text('creator');
            $table->jsonb('definition');
            $table->jsonb('manifest');
            $table->char('sha256', 64);
            $table->timestampTz('created_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->text('withdrawn_reason')->nullable();
            $table->index(['institution_id', 'sharing_id']);
            $table->index('lens_definition_id');
            $table->index('user_id');
        });
        DB::statement('ALTER TABLE lens_editions ADD CONSTRAINT lens_editions_withdrawn CHECK ((withdrawn_at IS NULL) = (withdrawn_reason IS NULL))');
        foreach (['purpose_id' => 'lens-purpose', 'sharing_id' => 'lens-sharing'] as $column => $vocabulary) {
            DB::statement("CREATE TRIGGER lens_editions_{$column}_vocabulary BEFORE INSERT OR UPDATE ON lens_editions FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('{$column}', 'https://workspace.openric.org/vocab/{$vocabulary}/')");
        }
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION lens_edition_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                free text[] := ARRAY['lens_definition_id', 'user_id', 'sharing_id', 'withdrawn_at', 'withdrawn_reason'];
            BEGIN
                IF (to_jsonb(NEW) - free) IS DISTINCT FROM (to_jsonb(OLD) - free) THEN
                    RAISE EXCEPTION 'a frozen lens result does not change; freeze another' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.withdrawn_at IS NOT NULL AND (NEW.withdrawn_at, NEW.withdrawn_reason, NEW.sharing_id) IS DISTINCT FROM (OLD.withdrawn_at, OLD.withdrawn_reason, OLD.sharing_id) THEN
                    RAISE EXCEPTION 'a withdrawn lens result stays withdrawn' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement('CREATE TRIGGER lens_editions_kept BEFORE UPDATE ON lens_editions FOR EACH ROW EXECUTE FUNCTION lens_edition_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('lens_editions');
        DB::statement('DROP FUNCTION IF EXISTS lens_edition_guard()');
    }
};
