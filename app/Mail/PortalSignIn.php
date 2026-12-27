<?php

namespace App\Mail;

use App\Models\Customer;
use App\Models\PortalToken;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PortalSignIn extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Customer $customer, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your sign-in link for '.config('garage.name'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.portal-sign-in',
            with: ['minutes' => PortalToken::MINUTES_VALID],
        );
    }
}
