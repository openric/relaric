<?php

// RelaRiC - transfer offer and selection (openric/relaric#64, twin of heratio#1855, roadmap 2.0). A transferring body
// (a department) offers a manifest with no files; the archive decides each line: take on, do not take on (with a
// reason), or query; the department sees each outcome; only the lines taken on are packaged and sent; the receipt is
// checked against the selection; the received items become one accession with their descriptions and an AIP. Lines
// not taken on go back to the department's disposal process.
//
//   transfer_bodies          a transferring body, its authority record (the donor) and the API key bound to it
//   transfer_body_officers   records officers who act for a body on the archive's own installation
//   transfer_destinations    where offers go (national, provincial, other), set up per jurisdiction
//   transfer_offers          one offer (the manifest header) and its life cycle; its accession is made on submission
//   transfer_offer_lines     one manifest line and the archive's decision on it
//   transfer_receipt_issues  missing, unexpected and failed-checksum items found on receipt, with their resolution
//
// Statuses, decisions, issue kinds, destination levels and reasons are vocabulary concepts, never enums; their
// notations are the codes of Heratio's exchange format, so a department on either system can transfer to an archive
// on the other.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const VOCAB = 'https://workspace.openric.org/vocab/';

    public function up(): void
    {
        foreach (['transfer-offer-status', 'transfer-line-decision', 'transfer-receipt-issue', 'transfer-destination-level', 'transfer-decline-reason'] as $name) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$name.ttl")));
        }
        $who = fn (Blueprint $table, string $column) => $table->foreignUuid($column)->nullable()->constrained('users')->nullOnDelete();

        Schema::create('transfer_bodies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->string('code', 50);
            $table->text('name');
            // The body as an authority record: the donor of the accession its transfers become.
            $table->foreignUuid('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('jurisdiction', 20)->nullable();
            // A department's own system submits offers with this key.
            $table->foreignUuid('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
        });

        Schema::create('transfer_body_officers', function (Blueprint $table) {
            $table->foreignUuid('body_id')->constrained('transfer_bodies')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['body_id', 'user_id']);
        });

        Schema::create('transfer_destinations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->string('code', 50);
            $table->text('name');
            $table->foreignUuid('level_id')->constrained('concepts')->restrictOnDelete();
            $table->string('jurisdiction', 20)->nullable();
            $table->foreignUuid('repository_id')->nullable()->constrained('repositories')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
        });

        Schema::create('transfer_offers', function (Blueprint $table) use ($who) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->string('reference', 50);
            $table->string('external_reference', 100)->nullable();
            $table->foreignUuid('body_id')->constrained('transfer_bodies')->restrictOnDelete();
            $table->foreignUuid('destination_id')->nullable()->constrained('transfer_destinations')->nullOnDelete();
            $table->text('title');
            $table->text('description')->nullable();
            $table->text('custodial_history')->nullable();
            $table->text('rights_statement')->nullable();
            $table->text('disposal_authority')->nullable();
            $table->foreignUuid('status_id')->constrained('concepts')->restrictOnDelete();
            // portal (an officer on this installation), file (an uploaded manifest) or api.
            $table->string('channel', 20)->default('portal');
            // The accession the offer is kept as from submission (its intake is the appraisal record, #58).
            $table->foreignUuid('accession_id')->nullable()->constrained('accessions')->nullOnDelete();
            $who($table, 'submitted_by_id');
            $table->timestampTz('submitted_at')->nullable();
            $who($table, 'decided_by_id');
            $table->timestampTz('decided_at')->nullable();
            $table->date('transfer_due')->nullable();
            // The package built here, or the one received, in the object store.
            $table->text('package_path')->nullable();
            $table->char('package_sha256', 64)->nullable();
            $table->timestampTz('packaged_at')->nullable();
            $table->timestampTz('transmitted_at')->nullable();
            $who($table, 'received_by_id');
            $table->timestampTz('received_at')->nullable();
            $who($table, 'receipt_closed_by_id');
            $table->timestampTz('receipt_closed_at')->nullable();
            $who($table, 'ingested_by_id');
            $table->timestampTz('ingested_at')->nullable();
            $table->foreignUuid('record_resource_id')->nullable()->constrained('record_resources')->nullOnDelete();
            $table->foreignUuid('package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['institution_id', 'reference']);
        });

        Schema::create('transfer_offer_lines', function (Blueprint $table) use ($who) {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->constrained('transfer_offers')->cascadeOnDelete();
            $table->integer('line_no');
            $table->text('reference');
            $table->text('title');
            $table->text('date_range')->nullable();
            $table->text('extent')->nullable();
            $table->text('format')->nullable();
            $table->text('disposal_authority')->nullable();
            $table->string('schedule_code', 100)->nullable();
            $table->text('access_restrictions')->nullable();
            $table->text('condition_note')->nullable();
            // The department's record, when it is described on this installation.
            $table->foreignUuid('source_record_id')->nullable()->constrained('record_resources')->nullOnDelete();
            $table->foreignUuid('decision_id')->nullable()->constrained('concepts')->restrictOnDelete();
            $table->foreignUuid('reason_id')->nullable()->constrained('concepts')->restrictOnDelete();
            $table->text('reason_note')->nullable();
            $who($table, 'decided_by_id');
            $table->timestampTz('decided_at')->nullable();
            $table->text('department_answer')->nullable();
            $table->text('package_key')->nullable();
            $table->char('package_sha256', 64)->nullable();
            $table->foreignUuid('disposal_action_id')->nullable()->constrained('disposal_actions')->nullOnDelete();
            $table->text('return_note')->nullable();
            // The description made from it on ingest.
            $table->foreignUuid('record_resource_id')->nullable()->constrained('record_resources')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['offer_id', 'line_no']);
        });

        Schema::create('transfer_receipt_issues', function (Blueprint $table) use ($who) {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->constrained('transfer_offers')->cascadeOnDelete();
            $table->foreignUuid('line_id')->nullable()->constrained('transfer_offer_lines')->cascadeOnDelete();
            $table->text('reference');
            $table->foreignUuid('kind_id')->constrained('concepts')->restrictOnDelete();
            $table->char('expected_sha256', 64)->nullable();
            $table->char('received_sha256', 64)->nullable();
            $table->text('resolution')->nullable();
            $who($table, 'resolved_by_id');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('created_at');
        });

        foreach ([['transfer_offers', 'status_id', 'transfer-offer-status'], ['transfer_destinations', 'level_id', 'transfer-destination-level'],
            ['transfer_offer_lines', 'decision_id', 'transfer-line-decision'], ['transfer_offer_lines', 'reason_id', 'transfer-decline-reason'],
            ['transfer_receipt_issues', 'kind_id', 'transfer-receipt-issue']] as [$table, $column, $vocabulary]) {
            DB::statement("CREATE TRIGGER {$table}_{$column}_vocabulary BEFORE INSERT OR UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('{$column}', '".self::VOCAB."{$vocabulary}/')");
        }
    }

    public function down(): void
    {
        foreach (['transfer_receipt_issues', 'transfer_offer_lines', 'transfer_offers', 'transfer_destinations', 'transfer_body_officers', 'transfer_bodies'] as $table) {
            Schema::dropIfExists($table);
        }
        // Concepts are kept: a value elsewhere may point to one.
    }
};
