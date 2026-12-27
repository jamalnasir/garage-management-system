<?php

namespace App\Mail;

use App\Http\Controllers\CustomerInvoiceController;
use App\Models\Invoice;
use App\Payments\PaymentGateway;
use App\Support\InvoicePdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Payment reminder: invoice {$this->invoice->number} from ".config('garage.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.payment-reminder',
            with: [
                'url' => CustomerInvoiceController::link($this->invoice),
                'canPayOnline' => app(PaymentGateway::class)->isConfigured(),
            ],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => InvoicePdf::make($this->invoice)->output(),
                "{$this->invoice->number}.pdf",
            )->withMime('application/pdf'),
        ];
    }
}
