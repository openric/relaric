<?php

// RelaRiC - SharePoint connections and the SharePoint source of a transfer offer (openric/relaric#76): the
// institution's own Microsoft Entra app registration, and for each manifest line the SharePoint item, its size and
// QuickXorHash when offered, and its library columns, kept as proposals for the description.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sharepoint_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institution_id')->constrained('institutions')->restrictOnDelete();
            $table->string('label', 200);
            $table->string('tenant_id', 100);
            $table->string('client_id', 36);
            // Encrypted by the model; never shown again once saved.
            $table->text('client_secret');
            $table->boolean('is_active')->default(false);
            $table->timestampTz('last_token_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        Schema::table('transfer_offers', function (Blueprint $table) {
            $table->foreignUuid('sharepoint_connection_id')->nullable()->constrained('sharepoint_connections')->nullOnDelete();
            $table->string('source_drive_id', 200)->nullable();
        });
        Schema::table('transfer_offer_lines', function (Blueprint $table) {
            $table->string('source_item_id', 200)->nullable();
            $table->bigInteger('source_size')->nullable();
            $table->string('source_quick_xor', 40)->nullable();
            $table->jsonb('source_metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transfer_offer_lines', fn (Blueprint $table) => $table->dropColumn(['source_item_id', 'source_size', 'source_quick_xor', 'source_metadata']));
        Schema::table('transfer_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sharepoint_connection_id');
            $table->dropColumn('source_drive_id');
        });
        Schema::dropIfExists('sharepoint_connections');
    }
};
