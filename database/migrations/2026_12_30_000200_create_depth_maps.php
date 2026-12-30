<?php

// RelaRiC - depth maps of images for the depth pop-out (openric/relaric#67, after Heratio's ahg_depth_map, heratio#1857):
// one per instantiation, made through the AI gateway or uploaded by hand, with the model, version and licence that made
// it and the inference that recorded the call; and the institution's depth settings, beside its other AI settings.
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
        foreach (['depth-map-status', 'depth-review', 'ai-service'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
        Schema::create('depth_maps', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->foreignUuid('instantiation_id')->unique()->constrained('instantiations')->cascadeOnDelete();
            $t->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            $t->foreignUuid('review_id')->constrained('concepts')->restrictOnDelete();
            // Null: the default rule decides; true: shown although it looks like a document; false: never.
            $t->boolean('include_override')->nullable();
            $t->boolean('manual')->default(false);
            $t->string('storage_path', 500)->nullable();
            $t->integer('width')->nullable();
            $t->integer('height')->nullable();
            $t->string('checksum', 64)->nullable();
            $t->string('model', 200)->nullable();
            $t->string('model_version', 100)->nullable();
            $t->string('model_licence', 100)->nullable();
            $t->foreignUuid('inference_id')->nullable()->constrained('ai_inferences')->nullOnDelete();
            $t->text('error')->nullable();
            $t->integer('attempts')->default(0);
            $t->string('batch', 40)->nullable();
            $t->foreignUuid('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('reviewed_at')->nullable();
            $t->timestampTz('generated_at')->nullable();
            $t->timestampsTz();
            $t->index(['institution_id', 'status_id']);
        });
        DB::statement("CREATE TRIGGER depth_maps_status_vocabulary BEFORE INSERT OR UPDATE OF status_id ON depth_maps FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('status_id', 'https://workspace.openric.org/vocab/depth-map-status/')");
        DB::statement("CREATE TRIGGER depth_maps_review_vocabulary BEFORE INSERT OR UPDATE OF review_id ON depth_maps FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('review_id', 'https://workspace.openric.org/vocab/depth-review/')");
        Schema::table('ai_settings', function (Blueprint $t) {
            // Heratio's depth settings, each off or at Heratio's default until chosen.
            $t->boolean('depth_enabled')->default(false);
            $t->boolean('depth_ai_enabled')->default(false);
            $t->string('depth_model', 200)->nullable();
            $t->string('depth_allowed_licences', 500)->nullable();
            $t->boolean('depth_require_review')->default(true);
            $t->integer('depth_text_threshold')->default(200);
            $t->integer('depth_strength')->default(40);
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', fn (Blueprint $t) => $t->dropColumn(['depth_enabled', 'depth_ai_enabled', 'depth_model', 'depth_allowed_licences', 'depth_require_review', 'depth_text_threshold', 'depth_strength']));
        Schema::dropIfExists('depth_maps');
    }
};
