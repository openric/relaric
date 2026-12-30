<?php

/*
 * RelaRiC - the ISAD(G) fields of an Archivematica AIP METS filled in on the unit its DIP was kept with
 * (openric/relaric#81, twin of PSIS's community metaIsadSyncPlugin support): the conflict rules in the Archivematica
 * settings, what each sync did kept with the package's link, and the terms it found and did not create, for review.
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHOICES = ['isad_on_different_id', 'isad_on_empty_id', 'isad_on_emptied_id'];

    public function up(): void
    {
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/isad-sync-choice.ttl')));
        Schema::table('archivematica_settings', function (Blueprint $table) {
            $table->boolean('isad_sync')->default(true);
            foreach (self::CHOICES as $column) {
                $table->foreignUuid($column)->nullable()->constrained('concepts')->restrictOnDelete();
            }
        });
        foreach (self::CHOICES as $column) {
            DB::statement("CREATE TRIGGER archivematica_settings_{$column}_vocabulary BEFORE INSERT OR UPDATE ON archivematica_settings FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('{$column}', 'https://workspace.openric.org/vocab/isad-sync-choice/')");
        }
        Schema::table('archivematica_links', fn (Blueprint $table) => $table->jsonb('isad_report')->nullable());
        Schema::create('archivematica_pending_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUuid('archivematica_link_id')->constrained('archivematica_links')->cascadeOnDelete();
            $table->foreignUuid('record_resource_id')->nullable()->constrained('record_resources')->nullOnDelete();
            $table->text('field');
            $table->text('value');
            $table->foreignUuid('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['archivematica_link_id', 'field', 'value']);
            $table->index(['institution_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archivematica_pending_terms');
        Schema::table('archivematica_links', fn (Blueprint $table) => $table->dropColumn('isad_report'));
        foreach (self::CHOICES as $column) {
            DB::statement("DROP TRIGGER IF EXISTS archivematica_settings_{$column}_vocabulary ON archivematica_settings");
        }
        Schema::table('archivematica_settings', function (Blueprint $table) {
            foreach (self::CHOICES as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn('isad_sync');
        });
    }
};
