<?php

// RelaRiC - the versions of an AI system's review policy (openric/relaric#59), after Heratio's PolicyVersionService: a
// new version whenever the policy a system is under changes, kept with its hash, so the policy in force on any date
// can be shown and checked.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai\Evidence;

use App\Audit\AuditChain;
use App\Audit\Crypto\JcsEncoder;
use App\Models\AiSystem;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PolicyVersions
{
    /** The policy a system is under: what a person must do before its output changes a record. */
    public static function policy(AiSystem $system): array
    {
        return ['service' => $system->service()->value('notation'), 'requires_human_review' => (bool) $system->requires_human_review,
            'dual_review_required' => (bool) $system->dual_review_required, 'human_oversight' => $system->human_oversight,
            'automation_bias_text' => $system->automation_bias_text, 'halted' => $system->halted_at !== null, 'halted_reason' => $system->halted_reason];
    }

    /** SHA-256 of the policy's RFC 8785 form, as the evidence verifier computes it. */
    public static function hash(array $policy): string
    {
        return hash('sha256', JcsEncoder::encode(json_decode(json_encode($policy, JSON_THROW_ON_ERROR))));
    }

    /** Record the system's policy as a new version, unless it is the one already in force. */
    public static function record(AiSystem $system, ?DateTimeInterface $from = null): void
    {
        $policy = self::policy($system);
        $hash = self::hash($policy);
        $latest = DB::table('ai_policy_versions')->where('ai_system_id', $system->id)->orderByDesc('valid_from')->value('policy_hash');
        if ($latest === $hash) {
            return;
        }
        DB::table('ai_policy_versions')->insert(['id' => (string) Str::uuid7(), 'institution_id' => $system->institution_id, 'ai_system_id' => $system->id,
            'service_id' => $system->service_id, 'policy' => json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            // To the microsecond, as the receipts are timed: a change made within the second of a contribution is not in force for it.
            'policy_hash' => $hash, 'valid_from' => AuditChain::timestamp(DateTimeImmutable::createFromInterface($from ?? now()))]);
    }

    /** The version in force for an institution's service at a time, or null when it had no AI system registered then. */
    public static function inForce(string $institutionId, string $serviceId, string $at): ?object
    {
        return DB::table('ai_policy_versions')->where(['institution_id' => $institutionId, 'service_id' => $serviceId])
            ->where('valid_from', '<=', $at)->orderByDesc('valid_from')->first();
    }
}
