<?php

// RelaRiC - an institution's AI settings (roadmap phase 17a): whether it uses the AI gateway at all, a monthly
// limit on calls, and the vision models that read printed pages.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'evidence_public', 'evidence_public_bundle', 'evidence_public_names', 'enabled', 'monthly_limit', 'ocr_model', 'ocr_fallback_model', 'chat_model', 'translation_target', 'translation_elements',
    'annif_project', 'annif_vocabulary_id', 'annif_limit', 'annif_threshold', 'annif_learned_at', 'updated_by_id', 'chatbot_public', 'chatbot_retention_days', 'chatbot_instructions', 'chatbot_daily_cap',
    'depth_enabled', 'depth_ai_enabled', 'depth_model', 'depth_allowed_licences', 'depth_require_review', 'depth_text_threshold', 'depth_strength'])]
class AiSetting extends Model
{
    use Audited, HasUuids;

    /** A new institution's conversations are kept for the configured default, 90 days unless AI_CHAT_RETENTION_DAYS says otherwise. */
    protected static function booted(): void
    {
        static::creating(fn (self $setting) => $setting->chatbot_retention_days ??= (int) config('workspace.ai.chat_retention_days'));
    }

    protected function casts(): array
    {
        return ['evidence_public' => 'boolean', 'evidence_public_bundle' => 'boolean', 'evidence_public_names' => 'boolean', 'enabled' => 'boolean', 'monthly_limit' => 'integer', 'translation_elements' => 'array', 'annif_limit' => 'integer', 'annif_threshold' => 'float', 'annif_learned_at' => 'immutable_datetime', 'chatbot_public' => 'boolean', 'chatbot_retention_days' => 'integer', 'chatbot_daily_cap' => 'integer',
            'depth_enabled' => 'boolean', 'depth_ai_enabled' => 'boolean', 'depth_require_review' => 'boolean', 'depth_text_threshold' => 'integer', 'depth_strength' => 'integer'];
    }
}
