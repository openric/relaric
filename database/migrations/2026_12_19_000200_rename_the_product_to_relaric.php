<?php

// Relaric - the product's new name in what an installation stores (version 1.4.0).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// OpenRiC Workspace became Relaric on 19 December 2026. An institution's own wording is kept by the English text it
// replaces, so each key follows its text, or the wording would be lost; the vocabularies' titles change with them.
// What is history stays as it was: the audit log, preservation events, and text a person wrote. So do identifiers.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** In this order, as the texts themselves were changed. */
    private const TEXT = [
        '/\\ban OpenRiC Workspace\\b/' => 'a Relaric installation', '/\\banother (OpenRiC )?Workspace\\b/' => 'another Relaric installation',
        '/\\bthis (OpenRiC )?Workspace\\b/' => 'this Relaric installation', '/\\b[Tt]he OpenRiC Workspace\\b/' => 'Relaric',
        '/\\b[Tt]he Workspace\\b/' => 'Relaric', '/\\bOpenRiC Workspace\\b/' => 'Relaric',
    ];

    public function up(): void
    {
        foreach (['interface_strings', 'interface_string_changes'] as $table) {
            foreach (DB::table($table)->where('key', 'like', '%Workspace%')->get() as $row) {
                $key = preg_replace(array_keys(self::TEXT), array_values(self::TEXT), $row->key);
                $taken = $table === 'interface_strings' && DB::table($table)->where(['institution_id' => $row->institution_id, 'locale' => $row->locale, 'key' => $key])->exists();
                if ($key !== $row->key && ! $taken) {
                    DB::table($table)->where('id', $row->id)->update(['key' => $key]);
                }
            }
        }
        DB::table('vocabularies')->where('title', 'like', 'OpenRiC Workspace %')->update(['title' => DB::raw("regexp_replace(title, '^OpenRiC Workspace ', 'Relaric ')")]);
        // Only where the product's own name was shown as the institution's, as on the demonstration.
        DB::table('institutions')->where('header_title', 'OpenRiC Workspace')->update(['header_title' => 'Relaric']);
        DB::table('institutions')->where('name', 'OpenRiC Workspace Demonstration Archive')->update(['name' => 'Relaric Demonstration Archive']);
    }

    // The names are not put back: going back a release keeps working with either.
    public function down(): void {}
};
