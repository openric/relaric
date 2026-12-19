<?php

// Relaric - the product's name in the catalogue introduction of the demonstration (version 1.4.1).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Only the demonstration's own sentence about the product: what an institution wrote about itself stays.
    private const OLD = 'OpenRiC Workspace is an archival management application';

    public function up(): void
    {
        DB::table('institutions')->where('catalogue_introduction', 'like', '%'.self::OLD.'%')
            ->update(['catalogue_introduction' => DB::raw("replace(catalogue_introduction, 'OpenRiC Workspace is an', 'Relaric is an')")]);
    }

    public function down(): void {}
};
