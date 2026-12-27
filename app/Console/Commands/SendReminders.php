<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Mail\AppointmentBooked;
use App\Mail\ReviewRequest;
use App\Mail\ServiceDue;
use App\Messaging\CustomerUpdates;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Vehicle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendReminders extends Command
{
    protected $signature = 'garage:send-reminders';

    protected $description = "Send tomorrow's appointment reminders, service-due and payment reminders, and review requests";

    public function __construct(private readonly CustomerUpdates $updates)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $appointments = Appointment::query()
            ->upcoming()
            ->whereNull('reminded_at')
            ->whereBetween('scheduled_at', [today()->addDay(), today()->addDay()->endOfDay()])
            ->whereRelation('customer', 'email', '!=', null)
            ->with(['customer', 'vehicle'])
            ->get()
            ->filter(fn (Appointment $appointment) => $this->attempt(function () use ($appointment) {
                Mail::to($appointment->customer->email)->send(new AppointmentBooked($appointment, reminder: true));

                $appointment->reminded_at = now();
                $appointment->save();
            }));

        $vehicles = Vehicle::query()
            ->serviceDue()
            ->whereNull('service_reminded_at')
            ->whereRelation('customer', 'email', '!=', null)
            ->with('customer')
            ->get()
            ->filter(fn (Vehicle $vehicle) => $this->attempt(function () use ($vehicle) {
                Mail::to($vehicle->customer->email)->send(new ServiceDue($vehicle));

                $vehicle->markReminded();
            }));

        $reviews = $this->askForReviews();
        $payments = $this->chasePayments();

        $this->info("Sent {$appointments->count()} appointment, {$vehicles->count()} service and {$payments} payment reminders, and asked for {$reviews} reviews.");

        return self::SUCCESS;
    }

    /**
     * Do one send. A failure, such as an address the mail server refuses,
     * is logged and the run carries on with the next one; otherwise a
     * single bad address would stop every reminder after it, every day.
     */
    private function attempt(callable $send): bool
    {
        try {
            $send();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Remind customers about overdue invoices, when the garage has that on.
     */
    private function chasePayments(): int
    {
        if (! config('garage.payment_reminders')) {
            return 0;
        }

        return Invoice::query()
            ->dueAReminder()
            ->whereRelation('customer', 'email', '!=', null)
            ->with(['customer', 'jobCard.vehicle', 'items', 'payments', 'creditNotes'])
            ->get()
            ->filter(fn (Invoice $invoice) => $this->attempt(fn () => $invoice->sendReminder()))
            ->count();
    }

    /**
     * The day after a vehicle is delivered, ask its owner for a review,
     * once, by email and by text where each is possible.
     */
    private function askForReviews(): int
    {
        if (blank(config('garage.review_url'))) {
            return 0;
        }

        return JobCard::query()
            ->where('status', JobStatus::Delivered)
            ->whereNull('review_requested_at')
            ->whereBetween('closed_at', [today()->subDays(7), today()])
            ->with(['customer', 'vehicle'])
            ->get()
            ->filter(function (JobCard $jobCard) {
                $asked = false;

                if (filled($jobCard->customer->email)) {
                    $asked = $this->attempt(fn () => Mail::to($jobCard->customer->email)->send(new ReviewRequest($jobCard)));
                }

                $asked = $this->updates->reviewRequest($jobCard) || $asked;

                // Marked either way, so a customer with no way to be
                // reached is not looked at again every morning.
                $jobCard->forceFill(['review_requested_at' => now()])->save();

                return $asked;
            })
            ->count();
    }
}
