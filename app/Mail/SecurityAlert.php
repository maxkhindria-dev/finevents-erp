<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SecurityAlert extends Mailable
{
    /**
     * @param  array<string, string>  $details
     */
    public function __construct(
        public readonly string $alertSubject,
        public readonly string $summary,
        public readonly array $details = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[FinEvents ERP security] '.$this->alertSubject);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.security-alert');
    }
}
