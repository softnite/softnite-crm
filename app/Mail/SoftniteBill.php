<?php

namespace App\Mail;

use App\Models\Central\WalletInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Softnite's bill to an Admin: the PDF, and a Pay button while the bill is unpaid. */
class SoftniteBill extends Mailable
{
    use Queueable;

    public function __construct(public WalletInvoice $invoice, public string $sellerName, private string $pdf) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->sellerName}: bill {$this->invoice->invoice_no}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.softnite-bill');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, str_replace('/', '-', $this->invoice->invoice_no).'.pdf')->withMime(
                'application/pdf',
            ),
        ];
    }
}
