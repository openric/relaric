<?php

// RelaRiC - questions to SPARQL that learn from corrected queries (openric/relaric#85): the queries an institution's
// staff corrected, each with its question and what the model had written, kept per institution as examples for later
// questions. The ai-service vocabulary gains "Writing SPARQL queries".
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
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/ai-service.ttl')));
        Schema::create('sparql_examples', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->text('question');
            $t->text('query');
            // What the model had written, before the person corrected it.
            $t->text('written')->nullable();
            $t->foreignUuid('inference_id')->nullable()->constrained('ai_inferences')->nullOnDelete();
            $t->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['institution_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sparql_examples');
    }
};
