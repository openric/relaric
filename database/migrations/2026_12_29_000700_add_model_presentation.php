<?php

// RelaRiC - floating presentation, scroll-in and View in your room by QR code for 3D models (openric/relaric#66, after
// Heratio's three_d_float_presentation_1856): the same settings on an institution's defaults and on one model, an empty
// value meaning "as the level above says", the modes and scroll movements as vocabulary rows, never enums.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['model_viewer_defaults', 'model_settings'];

    public function up(): void
    {
        foreach (['model-presentation-mode', 'model-scroll-behaviour'] as $vocabulary) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$vocabulary.ttl")));
        }
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignUuid('presentation_mode_id')->nullable()->constrained('concepts')->restrictOnDelete();
                $t->smallInteger('float_height_px')->nullable();
                $t->decimal('float_period_s', 4, 1)->nullable();
                $t->decimal('float_rotation_dps', 4, 1)->nullable();
                $t->boolean('float_shadow')->nullable();
                $t->decimal('float_shadow_strength', 3, 2)->nullable();
                $t->foreignUuid('scroll_behaviour_id')->nullable()->constrained('concepts')->restrictOnDelete();
                $t->decimal('scroll_start_scale', 3, 2)->nullable();
                $t->boolean('ar_qr_enabled')->nullable();
            });
            foreach (['presentation_mode_id' => 'model-presentation-mode', 'scroll_behaviour_id' => 'model-scroll-behaviour'] as $column => $vocabulary) {
                DB::statement("CREATE TRIGGER {$table}_{$column}_vocabulary BEFORE INSERT OR UPDATE OF $column ON $table FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('$column', 'https://workspace.openric.org/vocab/$vocabulary/')");
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['presentation_mode_id', 'scroll_behaviour_id'] as $column) {
                DB::statement("DROP TRIGGER IF EXISTS {$table}_{$column}_vocabulary ON $table");
            }
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('presentation_mode_id');
                $t->dropConstrainedForeignId('scroll_behaviour_id');
                $t->dropColumn(['float_height_px', 'float_period_s', 'float_rotation_dps', 'float_shadow', 'float_shadow_strength', 'scroll_start_scale', 'ar_qr_enabled']);
            });
        }
    }
};
