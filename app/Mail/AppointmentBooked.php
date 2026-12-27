<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AppointmentBooked extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * The same message confirms a new booking and, the day before,
     * reminds the customer of it.
     */
    public function __construct(public Appointment $appointment, public bool $reminder = false) {}

    public function envelope(): Envelope
    {
        $when = $this->appointment->scheduled_at->format('l j F \a\t H:i');

        return new Envelope(
            subject: $this->reminder ? "Reminder: your booking on {$when}" : "Your booking on {$when}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.appointment');
    }
}
