<?php

// RelaRiC - a contact point's type (a term of the contact-type vocabulary), the title of its contact person and a
// cellphone number beside the telephone; and a researcher's cellphone, encrypted as their telephone is.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_points', function (Blueprint $table) {
            $table->foreignUuid('contact_type_id')->nullable()->constrained('concepts')->restrictOnDelete();
            $table->string('title', 50)->nullable();
            $table->string('cellphone', 64)->nullable();
        });
        Schema::table('researchers', fn (Blueprint $table) => $table->text('cellphone')->nullable());
    }

    public function down(): void
    {
        Schema::table('researchers', fn (Blueprint $table) => $table->dropColumn('cellphone'));
        Schema::table('contact_points', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_type_id');
            $table->dropColumn(['title', 'cellphone']);
        });
    }
};
