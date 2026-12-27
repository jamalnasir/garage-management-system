<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Mail\AppointmentBooked;
use App\Mail\ServiceDue;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServiceReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivering_a_vehicle_sets_its_next_service_date(): void
    {
        config(['garage.service_interval_months' => 6]);

        $jobCard = JobCard::factory()->status(JobStatus::Ready)->create();

        $jobCard->moveTo(JobStatus::Delivered);

        $this->assertTrue($jobCard->vehicle->refresh()->next_service_on->isSameDay(today()->addMonths(6)));
    }

    public function test_a_date_set_by_hand_is_kept_when_it_is_still_ahead(): void
    {
        $vehicle = Vehicle::factory()->create(['next_service_on' => today()->addMonths(2)]);
        $jobCard = JobCard::factory()->for($vehicle)->create(['customer_id' => $vehicle->customer_id]);

        $jobCard->moveTo(JobStatus::Delivered);

        $this->assertTrue($vehicle->refresh()->next_service_on->isSameDay(today()->addMonths(2)));
    }

    public function test_the_due_list_leaves_out_vehicles_that_are_booked_in_or_in_the_workshop(): void
    {
        $due = Vehicle::factory()->create(['next_service_on' => today()->addDays(3)]);
        $overdue = Vehicle::factory()->create(['next_service_on' => today()->subMonth()]);
        Vehicle::factory()->create(['next_service_on' => today()->addMonths(3)]);
        Vehicle::factory()->create();

        $booked = Vehicle::factory()->create(['next_service_on' => today()]);
        Appointment::factory()->for($booked)->create();

        $inWorkshop = Vehicle::factory()->create(['next_service_on' => today()]);
        JobCard::factory()->for($inWorkshop)->create(['customer_id' => $inWorkshop->customer_id]);

        $this->assertSame(
            [$overdue->id, $due->id],
            Vehicle::serviceDue()->pluck('id')->all(),
        );

        $this->actingAs(User::factory()->create())
            ->get('/service-due')
            ->assertOk()
            ->assertSee($due->registration)
            ->assertDontSee($booked->registration);
    }

    public function test_a_reminder_can_be_emailed_from_the_due_list(): void
    {
        Mail::fake();

        $vehicle = $this->vehicleDue('amina@example.com');

        $this->actingAs(User::factory()->create())
            ->post("/vehicles/{$vehicle->id}/service-reminder")
            ->assertSessionHasNoErrors();

        Mail::assertSent(ServiceDue::class, fn (ServiceDue $mail) => $mail->hasTo('amina@example.com'));
        $this->assertNotNull($vehicle->refresh()->service_reminded_at);
    }

    public function test_the_daily_job_sends_each_service_reminder_once(): void
    {
        Mail::fake();

        $this->vehicleDue('amina@example.com');
        $this->vehicleDue(null);
        Vehicle::factory()->for(Customer::factory()->create(['email' => 'later@example.com']))
            ->create(['next_service_on' => today()->addMonths(4)]);

        $this->artisan('garage:send-reminders')->assertSuccessful();
        $this->artisan('garage:send-reminders')->assertSuccessful();

        Mail::assertSent(ServiceDue::class, 1);
    }

    public function test_the_daily_job_reminds_customers_of_tomorrows_appointments_once(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create(['email' => 'amina@example.com']);
        $tomorrow = Appointment::factory()->for(Vehicle::factory()->for($customer))->create(['scheduled_at' => today()->addDay()->setTime(11, 0)]);
        Appointment::factory()->for(Vehicle::factory()->for($customer))->create(['scheduled_at' => today()->addDays(4)]);

        $this->artisan('garage:send-reminders');
        $this->artisan('garage:send-reminders');

        Mail::assertSent(AppointmentBooked::class, 1);
        Mail::assertSent(AppointmentBooked::class, fn (AppointmentBooked $mail) => $mail->reminder
            && $mail->appointment->is($tomorrow));
        $this->assertNotNull($tomorrow->refresh()->reminded_at);
    }

    public function test_changing_the_service_date_starts_a_new_reminder_cycle(): void
    {
        $vehicle = $this->vehicleDue('amina@example.com');
        $vehicle->markReminded();

        $this->actingAs(User::factory()->create())
            ->put("/vehicles/{$vehicle->id}/next-service", ['next_service_on' => today()->addMonths(6)->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertNull($vehicle->refresh()->service_reminded_at);

        $this->actingAs(User::factory()->create())
            ->put("/vehicles/{$vehicle->id}/next-service", ['next_service_on' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($vehicle->refresh()->next_service_on);
    }

    public function test_whatsapp_links_need_an_international_number(): void
    {
        config(['garage.phone_country_code' => null]);

        $this->assertSame('https://wa.me/447700900123?text=Hello%20there', WhatsApp::link('+44 7700 900123', 'Hello there'));
        $this->assertSame('447700900123', WhatsApp::international('0044 7700 900123'));
        $this->assertNull(WhatsApp::link('0300 1234567', 'Hello'));

        config(['garage.phone_country_code' => '92']);

        $this->assertSame('923001234567', WhatsApp::international('0300-1234567'));
    }

    private function vehicleDue(?string $email): Vehicle
    {
        return Vehicle::factory()
            ->for(Customer::factory()->create(['email' => $email]))
            ->create(['next_service_on' => today()->addDays(2)]);
    }
}
