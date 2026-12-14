<?php

// OpenRiC Workspace - the finding aid an import was read from, kept as evidence (roadmap phase 28f, ADR 0028): each
// edition of it (the file, by its checksum), and what each edition said of each unit, beside the unit's own description.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const VOCAB = 'https://workspace.openric.org/vocab/';

    public function up(): void
    {
        Schema::create('inventory_editions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            // The finding aid, a unit of description of its own.
            $table->foreignUuid('record_resource_id')->constrained('record_resources')->restrictOnDelete();
            $table->foreignUuid('import_id')->nullable()->constrained('imports')->nullOnDelete();
            $table->foreignUuid('instantiation_id')->nullable()->constrained('instantiations')->nullOnDelete();
            // The identity its header gives (eadid or recordid); without one, only the same file is the same finding aid.
            $table->text('header_id')->nullable();
            $table->char('sha256', 64);
            $table->timestampTz('created_at');
            $table->unique(['record_resource_id', 'sha256']);
            $table->index(['institution_id', 'header_id']);
            $table->index(['institution_id', 'sha256']);
        });
        Schema::create('inventory_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inventory_edition_id')->constrained('inventory_editions')->cascadeOnDelete();
            $table->foreignUuid('record_resource_id')->constrained('record_resources')->cascadeOnDelete();
            $table->foreignUuid('element_id')->constrained('concepts')->restrictOnDelete();
            $table->string('language', 35);
            $table->text('value');
            // Where in the file: the element and the title it gives.
            $table->text('locator');
            $table->timestampTz('created_at');
            $table->unique(['inventory_edition_id', 'record_resource_id', 'element_id', 'language'], 'inventory_readings_once');
            $table->index('record_resource_id');
        });
        DB::statement("CREATE TRIGGER inventory_readings_element_vocabulary BEFORE INSERT OR UPDATE ON inventory_readings FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('element_id', '".self::VOCAB."description-element/')");

        foreach (['relation-type', 'representation-kind'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
        $id = DB::table('concepts')->where('iri', self::VOCAB.'relation-type/description')->value('id');
        DB::table('relation_types')->insert(['concept_id' => $id, 'ric_class' => 'rico:Relation', 'ric_property' => 'rico:describesOrDescribed', 'ric_inverse' => 'rico:isOrWasDescribedBy',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('relation_type_pairs')->insert(['relation_type_id' => $id, 'source_kind' => 'record', 'target_kind' => 'record']);
        $af = json_decode(file_get_contents(lang_path('af.json')), true);
        foreach (['en' => ['describes or described', 'is or was described by'], 'af' => [$af['describes or described'], $af['is or was described by']]] as $language => [$forward, $inverse]) {
            DB::table('relation_type_phrases')->insert(['id' => (string) Str::uuid7(), 'relation_type_id' => $id, 'language' => $language,
                'forward' => $forward, 'inverse' => $inverse, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('relation_types')->where('concept_id', DB::table('concepts')->where('iri', self::VOCAB.'relation-type/description')->value('id'))->delete();
        Schema::dropIfExists('inventory_readings');
        Schema::dropIfExists('inventory_editions');
    }
};
