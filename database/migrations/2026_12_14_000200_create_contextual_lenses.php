<?php

// OpenRiC Workspace - contextual lenses (ADR 0026; OpenRiC CDKR Document 02): a lens and its numbered revisions, each run
// of it, and the result each run kept. A revision and a result never change once written. The institution may lower the
// limits a lens runs under.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const VOCAB = 'https://workspace.openric.org/vocab/';

    public function up(): void
    {
        foreach (['lens-purpose', 'lens-direction', 'assertion-kind', 'review-status', 'representation-kind', 'lens-execution-status', 'lens-sharing', 'job-type'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }

        Schema::create('lens_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->text('iri')->unique();
            // Its maker; a shared lens outlives the account, and who may publish then looks after it.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('title');
            $table->foreignUuid('purpose_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('sharing_id')->constrained('concepts')->restrictOnDelete();
            $table->unsignedInteger('current_revision');
            $table->timestampsTz();
            $table->index(['institution_id', 'sharing_id']);
            $table->index('user_id');
        });

        Schema::create('lens_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lens_definition_id')->constrained('lens_definitions')->cascadeOnDelete();
            $table->unsignedInteger('number');
            // resources/schemas/lens-definition.schema.json.
            $table->jsonb('definition');
            $table->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['lens_definition_id', 'number']);
        });

        Schema::create('lens_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('lens_definition_id')->constrained('lens_definitions')->cascadeOnDelete();
            $table->foreignUuid('lens_revision_id')->constrained('lens_revisions')->cascadeOnDelete();
            // Whose read rights it ran under; none for the public's.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('is_public')->default(false);
            $table->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            $table->jsonb('limits');
            // The institution's audit chain when it ran: what the catalogue held then.
            $table->unsignedBigInteger('audit_seq')->default(0);
            $table->text('error_code')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['lens_definition_id', 'is_public', 'created_at']);
            $table->index('user_id');
        });
        DB::statement('ALTER TABLE lens_executions ADD CONSTRAINT lens_executions_whose CHECK (is_public = (user_id IS NULL))');

        Schema::create('lens_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lens_execution_id')->unique()->constrained('lens_executions')->cascadeOnDelete();
            $table->jsonb('manifest');
            // SHA-256 over the manifest's RFC 8785 canonical JSON.
            $table->char('sha256', 64);
            $table->timestampTz('created_at');
        });

        foreach ([['lens_definitions', 'purpose_id', 'lens-purpose'], ['lens_definitions', 'sharing_id', 'lens-sharing'],
            ['lens_executions', 'status_id', 'lens-execution-status']] as [$t, $column, $vocabulary]) {
            DB::statement("CREATE TRIGGER {$t}_{$column}_vocabulary BEFORE INSERT OR UPDATE ON {$t} FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('{$column}', '".self::VOCAB."{$vocabulary}/')");
        }
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION lens_kept_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- An account removed leaves its revisions without a name; nothing else about them changes.
                IF (to_jsonb(NEW) - 'created_by_id') IS DISTINCT FROM (to_jsonb(OLD) - 'created_by_id') THEN
                    RAISE EXCEPTION 'a lens''s revision or result does not change once kept; make another' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        foreach (['lens_revisions', 'lens_results'] as $t) {
            DB::statement("CREATE TRIGGER {$t}_kept BEFORE UPDATE ON {$t} FOR EACH ROW EXECUTE FUNCTION lens_kept_guard()");
        }

        Schema::table('institutions', fn (Blueprint $table) => $table->jsonb('lens_limits')->nullable());
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('lens_limits'));
        foreach (['lens_results', 'lens_executions', 'lens_revisions', 'lens_definitions'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('DROP FUNCTION IF EXISTS lens_kept_guard()');
    }
};
