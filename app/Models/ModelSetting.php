<?php

// RelaRiC - how one 3D model is shown, where it differs from its institution's defaults (roadmap phase 21, 3D objects; Heratio's object_3d_model display columns).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['instantiation_id', 'institution_id', 'auto_rotate', 'rotation_speed', 'camera_orbit', 'min_camera_orbit', 'max_camera_orbit', 'field_of_view', 'exposure', 'shadow_intensity', 'shadow_softness', 'neutral_lighting', 'background_color', 'ar_enabled', 'ar_fixed_scale', 'ar_placement_id', 'presentation_mode_id', 'float_height_px', 'float_period_s', 'float_rotation_dps', 'float_shadow', 'float_shadow_strength', 'scroll_behaviour_id', 'scroll_start_scale', 'ar_qr_enabled', 'xr_enabled', 'xr_enlarge_factor', 'kiosk_window_enabled', 'kiosk_screen_width_cm', 'kiosk_screen_height_cm', 'kiosk_distance_cm', 'kiosk_camera_fov_deg', 'kiosk_presence_timeout_s'])]
class ModelSetting extends Model
{
    use Audited;

    protected $primaryKey = 'instantiation_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['float_shadow' => 'boolean', 'ar_qr_enabled' => 'boolean', 'kiosk_window_enabled' => 'boolean', 'kiosk_screen_width_cm' => 'float', 'kiosk_screen_height_cm' => 'float', 'kiosk_distance_cm' => 'float', 'kiosk_camera_fov_deg' => 'float', 'kiosk_presence_timeout_s' => 'integer', 'xr_enabled' => 'boolean', 'xr_enlarge_factor' => 'float', 'float_height_px' => 'integer', 'float_period_s' => 'float', 'float_rotation_dps' => 'float', 'float_shadow_strength' => 'float', 'scroll_start_scale' => 'float', 'auto_rotate' => 'boolean', 'neutral_lighting' => 'boolean', 'ar_enabled' => 'boolean', 'ar_fixed_scale' => 'boolean', 'rotation_speed' => 'integer', 'exposure' => 'float', 'shadow_intensity' => 'float', 'shadow_softness' => 'float'];
    }
}
