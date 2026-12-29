<?php

// RelaRiC - community and Indigenous vocabularies (openric/relaric#63, twin of heratio#1854). A local vocabulary can belong
// to a community, an authority record of the institution, with its custodian, contact and the languages it names things in;
// its members and custodians see what the community restricts to itself, and propose terms, labels, notes and mappings,
// which a custodian or an archivist decides, every decision kept. A label, or a language's label and notes, can carry an
// access condition of its own, as a whole term already can (concept_protocols, 28 October 2026).
// Changed from Heratio: the community's labels and notes are the SKOS labels and notes concepts already keep, in any BCP 47
// language, and mappings are the concept_matches already kept, so indexing, search and SKOS export keep working; no
// separate label, note or mapping tables.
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
        foreach (['vocabulary-member-role', 'vocabulary-proposal-kind', 'vocabulary-proposal-status'] as $file) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$file.ttl")));
        }
        Schema::table('vocabularies', function (Blueprint $table) {
            $table->foreignUuid('community_id')->nullable()->constrained('agents')->restrictOnDelete();
            $table->foreignUuid('custodian_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('contact_name')->nullable();
            $table->text('contact_email')->nullable();
            // BCP 47 tags, space-separated: the languages the community names things in.
            $table->text('community_languages')->nullable();
        });
        Schema::create('vocabulary_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('vocabulary_id')->constrained('vocabularies')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained('concepts')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['vocabulary_id', 'user_id']);
        });
        Schema::table('concept_labels', fn (Blueprint $table) => $table->foreignUuid('access_condition_id')->nullable()->constrained('concepts')->restrictOnDelete());
        Schema::table('concept_alt_labels', fn (Blueprint $table) => $table->foreignUuid('access_condition_id')->nullable()->constrained('concepts')->restrictOnDelete());
        Schema::create('vocabulary_proposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUuid('vocabulary_id')->constrained('vocabularies')->cascadeOnDelete();
            $table->foreignUuid('concept_id')->nullable()->constrained('concepts')->cascadeOnDelete();
            $table->foreignUuid('kind_id')->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            // What is proposed: label, language, note, match type and target, by kind.
            $table->jsonb('payload');
            $table->foreignUuid('proposed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            // The concept a term proposal became.
            $table->foreignUuid('result_concept_id')->nullable()->constrained('concepts')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['vocabulary_id', 'status_id']);
        });
        foreach ([['vocabulary_members', 'role_id', 'vocabulary-member-role/'], ['vocabulary_proposals', 'kind_id', 'vocabulary-proposal-kind/'],
            ['vocabulary_proposals', 'status_id', 'vocabulary-proposal-status/'], ['concept_labels', 'access_condition_id', 'community-access-condition/'],
            ['concept_alt_labels', 'access_condition_id', 'community-access-condition/']] as [$t, $column, $vocabulary]) {
            DB::statement("CREATE TRIGGER {$t}_{$column}_vocabulary BEFORE INSERT OR UPDATE ON {$t} FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('{$column}', '".self::VOCAB.$vocabulary."')");
        }
        foreach (['concept_labels', 'concept_alt_labels'] as $t) {
            DB::statement("CREATE TRIGGER {$t}_access_condition_guard BEFORE INSERT OR UPDATE ON {$t} FOR EACH ROW EXECUTE FUNCTION access_condition_guard()");
        }
    }

    public function down(): void
    {
        foreach (['concept_labels', 'concept_alt_labels'] as $t) {
            DB::statement("DROP TRIGGER IF EXISTS {$t}_access_condition_guard ON {$t}");
            DB::statement("DROP TRIGGER IF EXISTS {$t}_access_condition_id_vocabulary ON {$t}");
            Schema::table($t, fn (Blueprint $table) => $table->dropConstrainedForeignId('access_condition_id'));
        }
        Schema::dropIfExists('vocabulary_proposals');
        Schema::dropIfExists('vocabulary_members');
        Schema::table('vocabularies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('community_id');
            $table->dropConstrainedForeignId('custodian_id');
            $table->dropColumn(['contact_name', 'contact_email', 'community_languages']);
        });
    }
};
