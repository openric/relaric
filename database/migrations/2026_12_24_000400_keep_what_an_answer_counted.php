<?php

// RelaRiC - what the catalogue's assistant counted for an answer (openric/relaric#38): how many records the search found
// and how many were given as sources, with a link to the whole search; the other names it also searched for; and, for an
// authority record the question names, its relations counted and dated. Kept with the answer, so it shows as it was.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->json('facts')->nullable());
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn('facts'));
    }
};
