<?php

// RelaRiC - passkeys and security keys (WebAuthn) as a second factor of sign-in (openric/relaric#41). Only what checks
// a signature is kept: the credential's id and public key, and its signature counter; nothing here can sign in.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('credential_id', 1400)->unique();
            $table->text('public_key');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('relying_party', 255);
            $table->timestampsTz();
            $table->timestampTz('last_used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
