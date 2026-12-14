<?php

// OpenRiC Workspace - condition reports on a unit of description or one of its instantiations, with the damage found and photographs of it (openric/workspace#20, ADR 0030; after Heratio's condition_report, condition_damage and condition_image tables).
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
        foreach (['condition-grade', 'condition-context', 'condition-priority', 'damage-type', 'damage-severity', 'condition-photo-type'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
        Schema::create('condition_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->text('iri')->unique();
            $table->foreignUuid('record_resource_id')->constrained('record_resources')->cascadeOnDelete();
            // The carrier examined, when it was one carrier and not the unit as a whole.
            $table->foreignUuid('instantiation_id')->nullable()->constrained('instantiations')->nullOnDelete();
            $table->date('examined_on');
            // Who examined it: the name as the report gives it, which need not be an account; and who entered it.
            $table->text('examiner');
            $table->foreignUuid('entered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('context_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('grade_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('priority_id')->constrained('concepts')->restrictOnDelete();
            foreach (['summary', 'recommendations', 'environment_notes', 'handling_notes', 'display_notes', 'storage_notes'] as $column) {
                $table->text($column)->nullable();
            }
            $table->date('next_check_on')->nullable();
            $table->timestampsTz();
            // Marked deleted, never removed, so its IRI keeps resolving.
            $table->timestampTz('deleted_at')->nullable();
            $table->index(['record_resource_id', 'examined_on']);
            $table->index(['institution_id', 'next_check_on']);
        });
        Schema::create('condition_damages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('condition_report_id')->constrained('condition_reports')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('severity_id')->constrained('concepts')->restrictOnDelete();
            // Where on the object, such as "folio 12, lower edge", and how large.
            $table->text('location')->nullable();
            $table->text('dimensions')->nullable();
            $table->text('description')->nullable();
            $table->boolean('treatment_required')->default(false);
            $table->text('treatment_notes')->nullable();
            $table->timestampsTz();
            $table->index('condition_report_id');
        });
        Schema::create('condition_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('condition_report_id')->constrained('condition_reports')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('concepts')->restrictOnDelete();
            // What it shows, also read out in place of the picture.
            $table->text('caption');
            $table->text('original_name');
            $table->text('storage_path');
            $table->text('mime_type');
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->text('scanned_with')->nullable();
            $table->timestampTz('scanned_at')->nullable();
            $table->foreignUuid('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('condition_report_id');
        });
        DB::statement("ALTER TABLE condition_reports ADD CONSTRAINT condition_reports_values CHECK (btrim(examiner) <> '' AND (next_check_on IS NULL OR next_check_on > examined_on))");
        DB::statement("ALTER TABLE condition_photos ADD CONSTRAINT condition_photos_values CHECK (btrim(caption) <> '' AND sha256 ~ '^[0-9a-f]{64}$')");
        DB::statement('CREATE TRIGGER condition_reports_iri_guard BEFORE UPDATE OR DELETE ON condition_reports FOR EACH ROW EXECUTE FUNCTION persistent_iri_guard()');
        foreach ([['condition_reports', 'context_id', 'condition-context'], ['condition_reports', 'grade_id', 'condition-grade'], ['condition_reports', 'priority_id', 'condition-priority'],
            ['condition_damages', 'type_id', 'damage-type'], ['condition_damages', 'severity_id', 'damage-severity'], ['condition_photos', 'type_id', 'condition-photo-type']] as [$table, $column, $vocabulary]) {
            DB::statement("CREATE TRIGGER {$table}_{$column}_vocabulary BEFORE INSERT OR UPDATE ON $table FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('$column', '".self::VOCAB."$vocabulary/')");
        }
    }

    public function down(): void
    {
        foreach (['condition_photos', 'condition_damages', 'condition_reports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
