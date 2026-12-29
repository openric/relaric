<?php

// RelaRiC - immersive headset mode for 3D models (openric/relaric#70, after Heratio's three_d_webxr_immersive_1860):
// whether the headset view is offered and how much "Enlarge" makes the model, on an institution's defaults and on one
// model, an empty value meaning "as the level above says".
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['model_viewer_defaults', 'model_settings'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('xr_enabled')->nullable();
                $t->decimal('xr_enlarge_factor', 4, 1)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['model_viewer_defaults', 'model_settings'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['xr_enabled', 'xr_enlarge_factor']));
        }
    }
};
