<?php

// RelaRiC - decision records: the records of decisions other systems make (openric/relaric#60, the lead implementation;
// Heratio's heratio#1851 follows it). A decision system an institution registers (one application that screens, approves
// or refuses), the body that runs it, the authority it acts under, the period allowed for a decision, the disposal class
// its records fall under and the series they belong to; one row for each request received, so a request with no
// decision after the period allowed can be found; one row for each decision, with its classified outcome, the versions in
// force, the human step and the record as captured, with its hash; the receipts of every intake, decision and disposal,
// canonicalised (RFC 8785), hash-chained and signed with the installation's Ed25519 key, carrying hashes only, so
// disposing of a record's content leaves the chain whole; and legal holds on a request, one person's requests or a
// system, which block disposal. Outcome classes are vocabulary rows.
// Changed from Heratio: an institution's own systems; RelaRiC had no legal holds, so these are decision records' own.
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
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/decision-outcome-class.ttl')));
        Schema::create('decision_systems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->string('code', 64);
            $table->text('name');
            $table->text('operator_name');
            $table->text('description')->nullable();
            $table->text('authority');
            $table->integer('decision_period_days')->default(30);
            $table->foreignUuid('disposal_class_id')->nullable()->constrained('disposal_classes')->nullOnDelete();
            $table->foreignUuid('record_resource_id')->nullable()->constrained('record_resources')->nullOnDelete();
            $table->foreignUuid('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
        });
        Schema::create('decision_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('system_id')->constrained('decision_systems')->restrictOnDelete();
            $table->string('request_ref', 191);
            $table->string('subject_ref', 191);
            $table->string('request_type', 100)->nullable();
            $table->timestampTz('received_at', 6);
            $table->timestampTz('due_at', 6)->nullable();
            $table->foreignUuid('accession_id')->nullable()->constrained('accessions')->nullOnDelete();
            $table->timestampTz('handed_over_at')->nullable();
            $table->timestampsTz();
            $table->unique(['system_id', 'request_ref']);
            $table->index(['institution_id', 'subject_ref']);
            $table->index(['institution_id', 'due_at']);
        });
        Schema::create('decision_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('system_id')->constrained('decision_systems')->restrictOnDelete();
            $table->foreignUuid('request_id')->unique()->constrained('decision_requests')->restrictOnDelete();
            $table->foreignUuid('outcome_class_id')->constrained('concepts')->restrictOnDelete();
            $table->string('outcome_code', 100)->nullable();
            $table->timestampTz('decided_at', 6);
            $table->boolean('human_involved');
            $table->string('ruleset_version', 191);
            $table->string('model_version', 191)->nullable();
            $table->string('config_version', 191)->nullable();
            // The record as captured, kept as the JSON text it was hashed from; null once disposed of.
            $table->text('content')->nullable();
            $table->char('content_sha256', 64);
            $table->foreignUuid('disposal_class_id')->nullable()->constrained('disposal_classes')->nullOnDelete();
            $table->date('retention_until')->nullable();
            $table->timestampTz('disposed_at')->nullable();
            $table->foreignUuid('disposed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('disposal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['institution_id', 'decided_at']);
        });
        DB::statement("CREATE TRIGGER decision_records_outcome_class_vocabulary BEFORE INSERT OR UPDATE OF outcome_class_id ON decision_records FOR EACH ROW EXECUTE FUNCTION concept_in_vocabulary('outcome_class_id', 'https://workspace.openric.org/vocab/decision-outcome-class/')");
        Schema::create('decision_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('seq')->unique();
            $table->string('event', 20);
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->uuid('request_id')->nullable()->index();
            $table->uuid('record_id')->nullable()->index();
            $table->string('ts', 30);
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64)->unique();
            $table->text('signature');
            $table->string('kid', 64);
            $table->string('alg', 16);
            $table->smallInteger('v');
            // The signed payload, kept as the JSON text it was signed from.
            $table->text('payload');
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION decision_receipts_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'decision_receipts is append-only' USING ERRCODE = 'restrict_violation';
            END $$
        SQL);
        DB::statement('CREATE TRIGGER decision_receipts_append_only BEFORE UPDATE OR DELETE ON decision_receipts FOR EACH ROW EXECUTE FUNCTION decision_receipts_append_only()');
        DB::statement('CREATE TRIGGER decision_receipts_no_truncate BEFORE TRUNCATE ON decision_receipts FOR EACH STATEMENT EXECUTE FUNCTION decision_receipts_append_only()');
        Schema::create('decision_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->foreignUuid('system_id')->nullable()->constrained('decision_systems')->restrictOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('decision_requests')->restrictOnDelete();
            $table->string('subject_ref', 191)->nullable();
            $table->text('reason');
            $table->foreignUuid('placed_by_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('placed_at');
            $table->foreignUuid('released_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('released_at')->nullable();
            $table->text('release_reason')->nullable();
        });
        // A hold names exactly one thing it holds.
        DB::statement('ALTER TABLE decision_holds ADD CONSTRAINT decision_holds_one_scope CHECK (num_nonnulls(system_id, request_id, subject_ref) = 1)');
    }

    public function down(): void
    {
        foreach (['decision_holds', 'decision_receipts', 'decision_records', 'decision_requests', 'decision_systems'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS decision_receipts_append_only()');
    }
};
