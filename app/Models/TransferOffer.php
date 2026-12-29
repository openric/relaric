<?php

// RelaRiC - one transfer offer: a transferring body's manifest, the archive's selection, the transfer of the lines
// taken on, its receipt and its ingest (openric/relaric#64, heratio#1855).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sharepoint_connection_id', 'source_drive_id', 'institution_id', 'reference', 'external_reference', 'body_id', 'destination_id', 'title', 'description', 'custodial_history', 'rights_statement',
    'disposal_authority', 'status_id', 'channel', 'accession_id', 'submitted_by_id', 'submitted_at', 'decided_by_id', 'decided_at', 'transfer_due', 'package_path',
    'package_sha256', 'packaged_at', 'transmitted_at', 'received_by_id', 'received_at', 'receipt_closed_by_id', 'receipt_closed_at', 'ingested_by_id', 'ingested_at',
    'record_resource_id', 'package_id'])]
class TransferOffer extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'transfer_due' => 'immutable_date', 'packaged_at' => 'immutable_datetime',
            'transmitted_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime', 'receipt_closed_at' => 'immutable_datetime', 'ingested_at' => 'immutable_datetime'];
    }

    public function body(): BelongsTo
    {
        return $this->belongsTo(TransferBody::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(TransferDestination::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function accession(): BelongsTo
    {
        return $this->belongsTo(Accession::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransferOfferLine::class, 'offer_id')->orderBy('line_no');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(TransferReceiptIssue::class, 'offer_id')->orderBy('created_at');
    }

    /** The status code, as the exchange format names it. */
    public function state(): string
    {
        return (string) $this->status->notation;
    }

    public function sharePointConnection(): BelongsTo
    {
        return $this->belongsTo(SharePointConnection::class, 'sharepoint_connection_id');
    }
}
