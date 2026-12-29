<?php

// RelaRiC - provable AI history and the evidence bundle (openric/relaric#59), after Heratio's heratio#1850: every
// version of the review policy of an AI system the institution registered, with its hash and the time it came into
// force, so an evidence bundle can show the policy in force when each AI contribution was made (the register keeps only
// the current one); and the institution's choices on what the public sees: the AI history panel on a published
// description, the bundle's download, and reviewers' names. All three are off until chosen.
// Changed from Heratio: the policy is kept on the AI system (Heratio's ai_oversight_policy), so its versions are too.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Ai\Evidence\PolicyVersions;
use App\Models\AiSystem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_policy_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignUuid('ai_system_id')->constrained('ai_systems')->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('concepts')->restrictOnDelete();
            $table->jsonb('policy');
            $table->char('policy_hash', 64);
            $table->timestampTz('valid_from', 6);
            $table->index(['institution_id', 'service_id', 'valid_from']);
        });
        // A version is history: it is never changed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ai_policy_versions_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'ai_policy_versions is append-only' USING ERRCODE = 'restrict_violation';
            END $$
        SQL);
        DB::statement('CREATE TRIGGER ai_policy_versions_append_only BEFORE UPDATE ON ai_policy_versions FOR EACH ROW EXECUTE FUNCTION ai_policy_versions_append_only()');
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->boolean('evidence_public')->default(false);
            $table->boolean('evidence_public_bundle')->default(false);
            $table->boolean('evidence_public_names')->default(false);
        });
        // Each system's policy as it stands is its first recorded version, in force since the system was last changed.
        foreach (AiSystem::all() as $system) {
            PolicyVersions::record($system, $system->updated_at ?? $system->created_at);
        }
    }

    public function down(): void
    {
        Schema::table('ai_settings', fn (Blueprint $table) => $table->dropColumn(['evidence_public', 'evidence_public_bundle', 'evidence_public_names']));
        Schema::dropIfExists('ai_policy_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS ai_policy_versions_append_only()');
    }
};
