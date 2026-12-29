<?php

// RelaRiC - 3D kiosk window mode (openric/relaric#68, after Heratio's three_d_kiosk_window_1858): a kiosk screen with
// its calibration, idle attract loop and presence time-out; its playlist of 3D models and Gaussian splats in order; and
// the defaults for one object's window view, on an institution's defaults and on one model.
// No face data is ever stored: there is deliberately no table for it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/model-kiosk-attract.ttl')));
        Schema::create('model_kiosks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $t->string('name', 191);
            $t->decimal('screen_width_cm', 7, 1);
            $t->decimal('screen_height_cm', 7, 1);
            $t->decimal('viewing_distance_cm', 7, 1);
            $t->decimal('camera_fov_deg', 5, 1);
            $t->foreignUuid('attract_mode_id')->constrained('concepts')->restrictOnDelete();
            $t->integer('item_seconds');
            $t->integer('presence_timeout_s');
            $t->boolean('is_active')->default(true);
            $t->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->unique(['institution_id', 'name']);
        });
        DB::statement("CREATE TRIGGER model_kiosks_attract_mode_vocabulary BEFORE INSERT OR UPDATE OF attract_mode_id ON model_kiosks FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('attract_mode_id', 'https://workspace.openric.org/vocab/model-kiosk-attract/')");
        Schema::create('model_kiosk_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('kiosk_id')->constrained('model_kiosks')->cascadeOnDelete();
            $t->foreignUuid('instantiation_id')->constrained('instantiations')->cascadeOnDelete();
            $t->integer('position');
            $t->unique(['kiosk_id', 'instantiation_id']);
        });
        foreach (['model_viewer_defaults', 'model_settings'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('kiosk_window_enabled')->nullable();
                $t->decimal('kiosk_screen_width_cm', 7, 1)->nullable();
                $t->decimal('kiosk_screen_height_cm', 7, 1)->nullable();
                $t->decimal('kiosk_distance_cm', 7, 1)->nullable();
                $t->decimal('kiosk_camera_fov_deg', 5, 1)->nullable();
                $t->integer('kiosk_presence_timeout_s')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['model_viewer_defaults', 'model_settings'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['kiosk_window_enabled', 'kiosk_screen_width_cm', 'kiosk_screen_height_cm', 'kiosk_distance_cm', 'kiosk_camera_fov_deg', 'kiosk_presence_timeout_s']));
        }
        Schema::dropIfExists('model_kiosk_items');
        Schema::dropIfExists('model_kiosks');
    }
};
