<?php

namespace App\Mail;

use App\Models\JobCard;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class EstimateReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public JobCard $jobCard) {}

    /**
     * The link outlives the prices, so a customer who opens it late is
     * told the estimate has run out instead of meeting a dead page.
     */
    public static function link(JobCard $jobCard): string
    {
        return URL::temporarySignedRoute(
            'estimates.show',
            now()->addDays((int) config('garage.estimate_valid_days') + 30),
            $jobCard,
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Estimate for your {$this->jobCard->vehicle->make} {$this->jobCard->vehicle->model} ({$this->jobCard->vehicle->registration})",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.estimate',
            with: [
                'url' => self::link($this->jobCard),
                'validUntil' => today()->addDays((int) config('garage.estimate_valid_days')),
            ],
        );
    }
}
