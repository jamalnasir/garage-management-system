<?php

namespace App\Mail;

use App\Models\Customer;
use App\Support\Statement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerStatement extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Customer $customer) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your statement from '.config('garage.name'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.statement',
            with: ['statement' => Statement::for($this->customer)],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => Statement::for($this->customer)->pdf()->output(),
                'statement-'.now()->format('Y-m-d').'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
