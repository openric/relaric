<?php

// RelaRiC - the product's name as it is shown, in what an installation stores (version 1.4.1).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Version 1.4.0 wrote Relaric. As in the migration before this one, the key of an institution's own wording follows the
// English text it replaces; history and text a person wrote stay as they were.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['interface_strings', 'interface_string_changes'] as $table) {
            foreach (DB::table($table)->where('key', 'like', '%Relaric%')->get() as $row) {
                $key = preg_replace('/\bRelaric\b/', 'RelaRiC', $row->key);
                $taken = $table === 'interface_strings' && DB::table($table)->where(['institution_id' => $row->institution_id, 'locale' => $row->locale, 'key' => $key])->exists();
                if ($key !== $row->key && ! $taken) {
                    DB::table($table)->where('id', $row->id)->update(['key' => $key]);
                }
            }
        }
        DB::table('vocabularies')->where('title', 'like', 'Relaric %')->update(['title' => DB::raw("regexp_replace(title, '^Relaric ', 'RelaRiC ')")]);
        // Only where the product's own name was shown as the institution's, as on the demonstration, and the
        // demonstration's own sentences about the product.
        DB::table('institutions')->where('header_title', 'Relaric')->update(['header_title' => 'RelaRiC']);
        DB::table('institutions')->where('name', 'Relaric Demonstration Archive')->update(['name' => 'RelaRiC Demonstration Archive']);
        DB::table('institutions')->where('catalogue_introduction', 'like', '%OpenRiC Workspace is an archival management application%')
            ->update(['catalogue_introduction' => DB::raw("replace(replace(catalogue_introduction, 'OpenRiC Workspace is an', 'RelaRiC is an'), 'catalogue of the demonstration Workspace', 'catalogue of the RelaRiC demonstration')")]);
    }

    // The spelling is not put back: going back a release keeps working with either.
    public function down(): void {}
};
