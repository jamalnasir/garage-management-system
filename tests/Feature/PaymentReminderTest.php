<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Mail\PaymentReminder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_overdue_invoices_are_chased_on_a_schedule_and_no_more_than_three_times(): void
    {
        Mail::fake();
        config(['garage.payment_reminders' => true, 'garage.payment_reminder_days' => 7]);

        $invoice = $this->invoiceFor('amina@example.com');
        $this->invoiceFor(null);

        // Due on the day it was issued; not chased until a week late.
        $this->travel(6)->days();
        $this->artisan('garage:send-reminders');
        Mail::assertNothingSent();

        $this->travel(1)->days();
        $this->artisan('garage:send-reminders');
        $this->artisan('garage:send-reminders');

        Mail::assertSent(PaymentReminder::class, 1);
        Mail::assertSent(PaymentReminder::class, fn (PaymentReminder $mail) => $mail->hasTo('amina@example.com') && $mail->invoice->is($invoice));
        $this->assertSame(1, $invoice->refresh()->reminders_sent);

        foreach (range(1, 5) as $week) {
            $this->travel(7)->days();
            $this->artisan('garage:send-reminders');
        }

        Mail::assertSent(PaymentReminder::class, Invoice::MAX_REMINDERS);
        $this->assertSame(Invoice::MAX_REMINDERS, $invoice->refresh()->reminders_sent);
    }

    public function test_nothing_is_chased_when_reminders_are_off_or_the_invoice_is_paid(): void
    {
        Mail::fake();

        $invoice = $this->invoiceFor('amina@example.com');
        $this->travel(30)->days();

        $this->artisan('garage:send-reminders');
        Mail::assertNothingSent();

        config(['garage.payment_reminders' => true]);

        $payment = new Payment(['amount' => $invoice->total, 'method' => PaymentMethod::Cash, 'paid_at' => now()]);
        $payment->invoice()->associate($invoice);
        $payment->jobCard()->associate($invoice->job_card_id);
        $payment->save();

        $this->artisan('garage:send-reminders');
        Mail::assertNothingSent();
    }

    public function test_a_reminder_can_be_sent_by_hand_from_an_overdue_invoice(): void
    {
        Mail::fake();

        $invoice = $this->invoiceFor('amina@example.com');
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post("/invoices/{$invoice->number}/reminder")
            ->assertSessionHasErrors('invoice');

        $this->travel(2)->days();

        $this->actingAs($advisor)
            ->get("/invoices/{$invoice->number}")
            ->assertOk()
            ->assertSee('No reminder has been sent');

        $this->actingAs($advisor)
            ->post("/invoices/{$invoice->number}/reminder")
            ->assertSessionHasNoErrors();

        Mail::assertSent(PaymentReminder::class, function (PaymentReminder $mail) use ($invoice) {
            $mail->assertSeeInHtml("Invoice {$invoice->number} is still unpaid");

            return count($mail->attachments()) === 1;
        });

        $this->assertSame(1, $invoice->refresh()->reminders_sent);
        $this->assertTrue($invoice->jobCard->events()->where('body', 'like', 'Payment reminder%')->exists());

        $this->actingAs($advisor)->get("/invoices/{$invoice->number}")->assertOk()->assertSee('Reminded 1 time');
    }

    public function test_a_reminder_needs_an_email_address(): void
    {
        Mail::fake();

        $invoice = $this->invoiceFor(null);
        $this->travel(2)->days();

        $this->actingAs(User::factory()->create())
            ->post("/invoices/{$invoice->number}/reminder")
            ->assertSessionHasErrors('invoice');

        Mail::assertNothingSent();
    }

    private function invoiceFor(?string $email): Invoice
    {
        $customer = Customer::factory()->create(['email' => $email]);
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer))->for($customer)->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 20000]);

        return Invoice::issueFor($jobCard);
    }
}
