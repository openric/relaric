<?php

// OpenRiC Workspace - a community's consent to a record, for Indigenous cultural and intellectual property, after Heratio's
// icip_consent (openric/workspace#19). The community is an authority record; the status is a vocabulary row; whether it
// has ended is its end date. The record's latest consent decides: once it has ended, or is refused or withdrawn, the
// record is put under an embargo with the reason "community consent ended" (IcipConsents::sync), which withholds it as
// every embargo does. Not exported, as community protocols are not (ADR 0008).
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
        foreach (['icip-consent-status.ttl', 'embargo-reason.ttl'] as $file) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$file")));
        }
        Schema::create('icip_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('record_resource_id')->constrained('record_resources')->cascadeOnDelete();
            $table->foreignUuid('community_id')->constrained('agents')->restrictOnDelete();
            $table->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            $table->date('granted_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('note')->nullable();
            $table->date('warned_on')->nullable();
            $table->timestampTz('ended_notice_at')->nullable();
            $table->foreignUuid('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            // Which was recorded last, to the microsecond and outside the transaction's clock: that one decides.
            $table->timestampTz('recorded_at', 6)->default(DB::raw('clock_timestamp()'));
            $table->timestampsTz();
            $table->index(['record_resource_id', 'recorded_at']);
        });
        DB::statement('ALTER TABLE icip_consents ADD CONSTRAINT icip_consents_dates CHECK (ends_on IS NULL OR granted_on IS NULL OR ends_on >= granted_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('icip_consents');
    }
};
