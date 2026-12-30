<?php

// RelaRiC - hologram exports of a 3D model (openric/relaric#69, after Heratio's object_3d_hologram_export, heratio#1859):
// who asked for which kind with which options, the background job that renders it, and the file it made. The job keeps
// the state (queued, running, done, failed), so there is no status column here.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['hologram-export-type', 'hologram-lighting', 'hologram-resolution', 'hologram-quilt-preset'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
        Schema::create('model_hologram_exports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->foreignUuid('instantiation_id')->constrained('instantiations')->cascadeOnDelete();
            $t->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('background_job_id')->nullable()->constrained('background_jobs')->nullOnDelete();
            $t->foreignUuid('export_type_id')->constrained('concepts')->restrictOnDelete();
            $t->jsonb('options');
            $t->string('credit_line', 500)->nullable();
            $t->string('storage_path', 500)->nullable();
            $t->string('mime_type', 100)->nullable();
            $t->bigInteger('size_bytes')->nullable();
            $t->jsonb('properties')->nullable();
            $t->text('error')->nullable();
            $t->timestampsTz();
            $t->index(['instantiation_id', 'created_at']);
        });
        DB::statement("CREATE TRIGGER model_hologram_exports_type_vocabulary BEFORE INSERT OR UPDATE OF export_type_id ON model_hologram_exports FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('export_type_id', 'https://workspace.openric.org/vocab/hologram-export-type/')");
    }

    public function down(): void
    {
        Schema::dropIfExists('model_hologram_exports');
    }
};
