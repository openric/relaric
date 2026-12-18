<?php

// OpenRiC Workspace - a community's consent to a record ending soon, or ended (openric/workspace#19), after Heratio's
// ahg:icip-check-expiry. A WorkspaceMail, sent through Outbox, in the recipient's language, to an account of the
// institution only.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Mail;

use App\Models\IcipConsent;
use App\Models\User;
use App\Relations\EntityKinds;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class IcipConsentMail extends WorkspaceMail
{
    public const EVENTS = ['ending' => 'Community consent ending on :date: :record', 'ended' => 'Community consent ended: :record'];

    public function __construct(User $recipient, public IcipConsent $consent, public string $event)
    {
        parent::__construct($recipient);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __(self::EVENTS[$this->event], ['record' => EntityKinds::label($this->consent->record), 'date' => $this->consent->ends_on?->format('Y-m-d')]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.icip-consent');
    }

    public function whatsappLink(): string
    {
        return route('records.show', $this->consent->record);
    }
}
