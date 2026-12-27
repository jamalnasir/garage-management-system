<?php

namespace App\Mail;

use App\Models\PurchaseOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PurchaseOrderSent extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PurchaseOrder $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Purchase order {$this->order->number} from ".config('garage.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.purchase-order');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => Pdf::loadView('pdf.purchase-order', ['order' => $this->order])
                    ->setOption('enable_font_subsetting', true)
                    ->output(),
                "{$this->order->number}.pdf",
            )->withMime('application/pdf'),
        ];
    }
}
