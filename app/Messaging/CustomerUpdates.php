<?php

namespace App\Messaging;

use App\Http\Controllers\CustomerInvoiceController;
use App\Models\JobCard;
use App\Support\WhatsApp;
use Throwable;

/**
 * The short messages customers get as their vehicle moves through the
 * workshop. A failed message is logged on the job and never stops the
 * work that triggered it.
 */
class CustomerUpdates
{
    public const CHANNELS = ['off' => 'Do not send', 'sms' => 'Text message (SMS)', 'whatsapp' => 'WhatsApp'];

    public function __construct(private readonly TextMessenger $messenger) {}

    /**
     * The channel in use, or null when updates are off or not set up.
     */
    public function channel(): ?string
    {
        $channel = config('garage.customer_updates');

        return $channel !== 'off' && $this->messenger->supports((string) $channel) ? $channel : null;
    }

    public function checkedIn(JobCard $jobCard): void
    {
        $vehicle = $jobCard->vehicle;

        $this->send($jobCard, 'checked_in', 'Check-in confirmation',
            '%s: we have your %s (%s) in the workshop. Your job number is %s. We will text you when there is news.',
            [config('garage.name'), "{$vehicle->make} {$vehicle->model}", $vehicle->registration, $jobCard->number],
        );
    }

    public function estimateReady(JobCard $jobCard, string $url): bool
    {
        $vehicle = $jobCard->vehicle;

        return $this->send($jobCard, 'estimate_ready', 'Estimate link',
            '%s: the estimate for your %s is ready. See it and tell us what to go ahead with: %s',
            [config('garage.name'), "{$vehicle->make} {$vehicle->model}", $url],
        );
    }

    public function readyForPickup(JobCard $jobCard): void
    {
        $vehicle = $jobCard->vehicle;
        // On an insurance job the owner's invoice is the one for the excess.
        $invoice = $jobCard->invoices()->where('customer_id', $jobCard->customer_id)->first();

        if ($invoice) {
            $this->send($jobCard, 'ready_with_invoice', 'Ready for pickup',
                '%s: your %s (%s) is ready for pickup. Your invoice: %s',
                [config('garage.name'), "{$vehicle->make} {$vehicle->model}", $vehicle->registration, CustomerInvoiceController::link($invoice)],
            );

            return;
        }

        $this->send($jobCard, 'ready', 'Ready for pickup',
            '%s: your %s (%s) is ready for pickup.',
            [config('garage.name'), "{$vehicle->make} {$vehicle->model}", $vehicle->registration],
        );
    }

    public function reviewRequest(JobCard $jobCard): bool
    {
        return $this->send($jobCard, 'review', 'Review request',
            '%s: thank you for trusting us with your car. If you were happy with the work, a short review helps us a lot: %s',
            [config('garage.name'), (string) config('garage.review_url')],
        );
    }

    /**
     * @param  list<string>  $values
     */
    private function send(JobCard $jobCard, string $template, string $label, string $wording, array $values): bool
    {
        $channel = $this->channel();
        $customer = $jobCard->customer;

        if ($channel === null || ! $customer->accepts_messages) {
            return false;
        }

        $number = WhatsApp::international($customer->phone);

        if ($number === null) {
            $jobCard->log("{$label} not sent: {$customer->phone} is not a full international number.");

            return false;
        }

        try {
            $this->messenger->send($channel, '+'.$number, vsprintf($wording, $values), $template, $values);
        } catch (Throwable $exception) {
            report($exception);

            $jobCard->log("{$label} could not be sent to the customer.");

            return false;
        }

        $jobCard->log("{$label} sent to the customer by ".($channel === 'sms' ? 'text message' : 'WhatsApp').'.');

        return true;
    }
}
