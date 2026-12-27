<?php

// RelaRiC - reparative description review (roadmap 2, #72, twin of heratio#1862): guideline packs of terms, in the
// MicroPasts guideline format that Heratio's packs share, and the terms a scan found in descriptions and authority
// records, each with the decision a reviewer made: revised, kept as is with a reason, or put off. The revision itself
// is an ordinary edit of the description, so its earlier text stays in the version history; the finding keeps the
// versions before and after, the reviewer, the reason and the rule (pack, version, rule id) used.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['guideline-severity', 'language-finding-status', 'ai-service'] as $name) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$name.ttl")));
        }

        Schema::create('guideline_packs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->text('name');
            $table->text('version');
            $table->text('description')->nullable();
            $table->text('licence')->nullable();
            // The pack's own categories: key => label, as the MicroPasts format carries them.
            $table->jsonb('categories');
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('imported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['institution_id', 'name', 'version']);
        });

        Schema::create('guideline_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('guideline_pack_id')->constrained('guideline_packs')->cascadeOnDelete();
            $table->text('rule_key');
            $table->text('term');
            $table->text('pattern');
            $table->boolean('is_regex')->default(false);
            $table->boolean('case_sensitive')->default(false);
            $table->text('category');
            $table->foreignUuid('severity_id')->constrained('concepts')->restrictOnDelete();
            $table->text('explanation')->nullable();
            $table->jsonb('alternatives');
            $table->text('citation')->nullable();
            $table->boolean('exempt_in_quotes')->default(true);
            $table->jsonb('exempt_contexts');
            $table->integer('position');
            $table->unique(['guideline_pack_id', 'rule_key']);
        });

        Schema::create('language_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            // A unit of description (record_resources) or an authority record (agents).
            $table->text('subject_table');
            $table->uuid('subject_id');
            // The element's notation, or the name type's for a title or name, and the value's language.
            $table->text('field');
            $table->text('language');
            // The rule, and what it was when the scan ran, so a decision still says which rule after the pack changes.
            $table->foreignUuid('guideline_rule_id')->nullable()->constrained('guideline_rules')->nullOnDelete();
            $table->text('pack_name');
            $table->text('pack_version');
            $table->text('rule_key');
            $table->text('matched_text');
            $table->integer('offset');
            $table->text('excerpt');
            $table->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            // A model's suggestion through the AI gateway, when asked for; never applied without a reviewer.
            $table->text('suggestion')->nullable();
            $table->foreignUuid('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('reason')->nullable();
            $table->text('revised_text')->nullable();
            $table->text('content_note')->nullable();
            $table->integer('version_before')->nullable();
            $table->integer('version_after')->nullable();
            $table->timestampsTz();
            $table->index(['subject_table', 'subject_id']);
            $table->index(['institution_id', 'status_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('language_findings');
        Schema::dropIfExists('guideline_rules');
        Schema::dropIfExists('guideline_packs');
    }
};
