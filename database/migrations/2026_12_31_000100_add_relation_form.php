<?php

// RelaRiC - how a relation is written in RiC-O (openric/relaric#82): as a described relation, its own rico:Relation
// node, or as its direct property only, chosen in the editor; none chosen keeps the rule from before (the property,
// and the node as well when the relation carries something the property cannot say). The idea comes from FieldArchive,
// which has no licence, so no code of it is used.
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
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/relation-form.ttl')));
        Schema::table('relations', function (Blueprint $t) {
            $t->foreignUuid('form_id')->nullable()->constrained('concepts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('relations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('form_id');
        });
    }
};
