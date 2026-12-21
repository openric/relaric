<?php

// RelaRiC - the institution's currency (Settings), offered first wherever an amount is given. The amounts already kept
// stay in the currency they were given in; a new one no longer falls back on the South African rand.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables whose currency was the rand unless said otherwise. */
    private const TABLES = ['accession_appraisals', 'accession_valuations', 'agreements', 'shop_settings', 'orders', 'reproduction_requests'];

    public function up(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->char('currency', 3)->nullable());
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE $table ALTER COLUMN currency DROP DEFAULT, ALTER COLUMN currency DROP NOT NULL");
        }
        DB::statement('ALTER TABLE research_funding ALTER COLUMN currency_id DROP NOT NULL');
    }

    /** The currency goes back to its default; the columns stay open to rows made without one. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE $table ALTER COLUMN currency SET DEFAULT 'ZAR'");
        }
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('currency'));
    }
};
