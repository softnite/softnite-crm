<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One notification as an email (App\Services\Alerts\Alerts). */
class AlertMail extends Mailable
{
    public function __construct(public string $text, public string $company) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->company}: {$this->text}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.alert');
    }
}
