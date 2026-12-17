<?php

// OpenRiC Workspace - the error log: each fault reported by a web request, a queue job or a scheduled command, kept for
// the installation's operators to read and resolve, as Heratio's ahg_error_log (openric/workspace#21). A fault that
// recurs while open is one row with a count, as Heratio's fingerprint of class, message, file and line.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('fingerprint', 40)->index();
            // The HTTP status, when the fault was one; else empty (a server error, or a command).
            $table->smallInteger('status_code')->nullable();
            $table->text('exception_class');
            $table->text('message');
            $table->text('file');
            $table->integer('line');
            // Where it was met: the method and route of a request, or the command. No query string, address or agent.
            $table->text('origin')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('trace')->nullable();
            $table->integer('occurrences')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at')->index();
            $table->boolean('is_read')->default(false);
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignUuid('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_log');
    }
};
