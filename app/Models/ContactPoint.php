<?php

// RelaRiC - a contact point of an entity (ISDIAH 5.2; ISAAR(CPF) later).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

#[Fillable(['institution_id', 'subject_table', 'subject_id', 'is_primary', 'contact_type_id', 'label', 'title', 'contact_person', 'street_address', 'city', 'region', 'postal_code', 'country_code', 'telephone', 'cellphone', 'fax', 'email', 'website', 'latitude', 'longitude', 'note'])]
class ContactPoint extends Model
{
    use Audited, HasUuids;

    /** The editable fields, in form order. */
    public const FIELDS = ['contact_type_id', 'label', 'title', 'contact_person', 'street_address', 'city', 'region', 'postal_code', 'country_code', 'telephone', 'cellphone', 'fax', 'email', 'website', 'latitude', 'longitude', 'note'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function contactType(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'contact_type_id');
    }

    /** The types a form offers, those the institution added among them. */
    public static function types(): Collection
    {
        return Concept::choices(Vocab::BASE.'contact-type/')->with('labels')->get();
    }

    /** What it is called: its own label, else its type. */
    public function heading(): string
    {
        return $this->label ?: ($this->contactType?->label(Vocab::languages()) ?? __('Contact'));
    }

    /** The contact person with their title. */
    public function person(): ?string
    {
        return trim($this->title.' '.$this->contact_person) ?: null;
    }
}
