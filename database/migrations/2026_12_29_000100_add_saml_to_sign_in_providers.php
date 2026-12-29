<?php

// RelaRiC - SAML 2.0 identity providers beside OpenID Connect (openric/relaric#75, approved by Dr Johan Pieterse on
// 29 December 2026). A provider says which protocol it speaks (sign-in-protocol vocabulary; none means OpenID Connect,
// as every provider made before this was). A SAML provider keeps the identity provider's entity ID, its single sign-on
// address and its signing certificate, read from the metadata an administrator pastes in, and the attributes that name
// the person; the OpenID Connect fields are then empty.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        app(SkosImporter::class)->import(file_get_contents(resource_path('vocabularies/sign-in-protocol.ttl')));
        Schema::table('sign_in_providers', function (Blueprint $table) {
            $table->foreignUuid('protocol_id')->nullable()->constrained('concepts')->restrictOnDelete();
            $table->text('issuer_url')->nullable()->change();
            $table->text('client_id')->nullable()->change();
            $table->text('client_secret')->nullable()->change();
            $table->text('saml_entity_id')->nullable();
            $table->text('saml_sso_url')->nullable();
            // PEM, without its armour lines; more than one when the identity provider is rolling its key over.
            $table->jsonb('saml_certificates')->nullable();
            // Which attribute names the person: empty means the NameID; SAFIRE sends eduPersonPrincipalName.
            $table->text('saml_subject_attribute')->nullable();
            $table->text('saml_email_attribute')->nullable();
            $table->text('saml_name_attribute')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sign_in_providers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('protocol_id');
            $table->dropColumn(['saml_entity_id', 'saml_sso_url', 'saml_certificates', 'saml_subject_attribute', 'saml_email_attribute', 'saml_name_attribute']);
        });
    }
};
