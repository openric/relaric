<?php

// RelaRiC - the voices that read descriptions and transcriptions aloud (openric/relaric#62, after Heratio's
// ahg_tts_voice, heratio#1853): for each language, the AI gateway voice that reads it, per institution. A language with
// no voice is never read in another language's voice. The ai-service vocabulary gains "Reading aloud".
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
        Schema::create('tts_voices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->string('language', 16);
            $t->string('voice', 191);
            $t->string('note', 255)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['institution_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tts_voices');
    }
};
