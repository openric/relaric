<?php

// RelaRiC - a SharePoint connection: the institution's own Microsoft Entra app registration, read by Microsoft Graph
// with application permission Sites.Read.All or Sites.Selected (openric/relaric#76). Off until switched on.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'label', 'tenant_id', 'client_id', 'client_secret', 'is_active', 'last_token_at', 'last_error', 'created_by_id'])]
class SharePointConnection extends Model
{
    use Audited, HasUuids;

    protected $table = 'sharepoint_connections';

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted', 'is_active' => 'boolean', 'last_token_at' => 'immutable_datetime'];
    }

    /** The secret, even encrypted, stays out of the audit trail; that it changed is not worth a row. */
    public function notAudited(): array
    {
        return ['client_secret', 'last_token_at', 'last_error'];
    }
}
