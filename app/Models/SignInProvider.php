<?php

// RelaRiC - an identity provider the institution's people sign in with, by OpenID Connect (AtoM's
// arOidcPlugin providers; roadmap phase 12b), or by SAML 2.0 (openric/relaric#75). The client secret is encrypted.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'label', 'protocol_id', 'issuer_url', 'client_id', 'client_secret', 'scopes', 'match_id', 'roles_claim', 'role_map', 'accepts_requests', 'is_active', 'created_by_id',
    'saml_entity_id', 'saml_sso_url', 'saml_certificates', 'saml_subject_attribute', 'saml_email_attribute', 'saml_name_attribute'])]
class SignInProvider extends Model
{
    use Audited, HasUuids;

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted', 'scopes' => 'array', 'role_map' => 'array', 'saml_certificates' => 'array', 'accepts_requests' => 'boolean', 'is_active' => 'boolean'];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'match_id');
    }

    /** The protocol it speaks; none recorded means OpenID Connect, as every provider made before SAML was. */
    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'protocol_id');
    }

    public function isSaml(): bool
    {
        return $this->protocol?->notation === 'saml';
    }
}
