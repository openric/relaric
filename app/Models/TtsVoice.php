<?php

// RelaRiC - the AI gateway voice that reads one language aloud, for an institution (openric/relaric#62, Heratio's
// ahg_tts_voice, heratio#1853).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'language', 'voice', 'note', 'active'])]
class TtsVoice extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
