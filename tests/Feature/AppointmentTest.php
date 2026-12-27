<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Mail\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_an_appointment_emails_the_customer_a_confirmation(): void
    {
        Mail::fake();

        $vehicle = $this->vehicleOwnedBy('amina@example.com');
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/appointments', [
                'vehicle_id' => $vehicle->id,
                'scheduled_at' => now()->addDays(2)->format('Y-m-d\T09:30'),
                'reason' => 'Full service',
            ])
            ->assertRedirect(route('appointments.index'));

        $appointment = Appointment::sole();

        $this->assertSame(AppointmentStatus::Booked, $appointment->status);
        $this->assertTrue($appointment->customer->is($vehicle->customer));
        $this->assertTrue($appointment->bookedBy->is($advisor));

        Mail::assertSent(AppointmentBooked::class, fn (AppointmentBooked $mail) => $mail->hasTo('amina@example.com')
            && ! $mail->reminder);
    }

    public function test_a_customer_without_an_email_address_can_still_be_booked_in(): void
    {
        Mail::fake();

        $this->actingAs(User::factory()->create())
            ->post('/appointments', [
                'vehicle_id' => $this->vehicleOwnedBy(null)->id,
                'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'reason' => 'Brake check',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Appointment::count());
        Mail::assertNothingSent();
    }

    public function test_an_appointment_cannot_be_booked_in_the_past(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/appointments', [
                'vehicle_id' => Vehicle::factory()->create()->id,
                'scheduled_at' => now()->subHour()->format('Y-m-d\TH:i'),
                'reason' => 'Service',
            ])
            ->assertSessionHasErrors('scheduled_at');
    }

    public function test_moving_an_appointment_sends_a_new_confirmation_and_resets_the_reminder(): void
    {
        Mail::fake();

        $appointment = Appointment::factory()
            ->for($this->vehicleOwnedBy('amina@example.com'))
            ->create(['reminded_at' => now()]);

        $this->actingAs(User::factory()->create())
            ->put("/appointments/{$appointment->id}", [
                'scheduled_at' => now()->addDays(9)->format('Y-m-d\T14:00'),
                'reason' => $appointment->reason,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($appointment->refresh()->reminded_at);
        $this->assertSame('14:00', $appointment->scheduled_at->format('H:i'));
        Mail::assertSent(AppointmentBooked::class, 1);
    }

    public function test_checking_in_from_an_appointment_links_it_to_the_job_card(): void
    {
        $appointment = Appointment::factory()->create(['reason' => 'Full service']);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get("/job-cards/create?vehicle={$appointment->vehicle_id}&appointment={$appointment->id}")
            ->assertOk()
            ->assertSee('Full service');

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => $appointment->vehicle_id,
                'appointment_id' => $appointment->id,
                'complaint' => 'Full service',
            ])
            ->assertSessionHasNoErrors();

        $appointment->refresh();

        $this->assertSame(AppointmentStatus::Arrived, $appointment->status);
        $this->assertTrue($appointment->jobCard->is(JobCard::sole()));
    }

    public function test_an_appointment_for_another_vehicle_is_not_linked(): void
    {
        $appointment = Appointment::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post('/job-cards', [
                'vehicle_id' => Vehicle::factory()->create()->id,
                'appointment_id' => $appointment->id,
                'complaint' => 'Service',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(AppointmentStatus::Booked, $appointment->refresh()->status);
    }

    public function test_an_appointment_can_be_cancelled(): void
    {
        $appointment = Appointment::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch("/appointments/{$appointment->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
        $this->assertSame(0, Appointment::upcoming()->count());
    }

    public function test_arrived_cannot_be_set_without_a_job_card(): void
    {
        $appointment = Appointment::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch("/appointments/{$appointment->id}/status", ['status' => 'arrived'])
            ->assertSessionHasErrors('status');
    }

    public function test_technicians_cannot_manage_appointments(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/appointments')->assertForbidden();
        $this->actingAs($technician)->get('/service-due')->assertForbidden();
    }

    public function test_appointment_pages_render(): void
    {
        $today = Appointment::factory()->create(['scheduled_at' => now()->addMinutes(5)]);
        $missed = Appointment::factory()->create(['scheduled_at' => now()->subDays(2)]);

        $this->actingAs(User::factory()->create());

        $this->get('/appointments')->assertOk()->assertSee($today->vehicle->registration)->assertDontSee($missed->vehicle->registration);
        $this->get('/appointments?past=1')->assertOk()->assertSee($missed->vehicle->registration)->assertSee('Not checked in');
        $this->get('/appointments/create')->assertOk();
        $this->get('/appointments/create?q='.$today->vehicle->registration)->assertOk()->assertSee('Book');
        $this->get('/appointments/create?vehicle='.$today->vehicle_id)->assertOk();
        $this->get("/appointments/{$today->id}/edit")->assertOk();

        if ($today->scheduled_at->isToday()) {
            $this->get('/board')->assertOk()->assertSee('Booked in today');
        }
    }

    private function vehicleOwnedBy(?string $email): Vehicle
    {
        return Vehicle::factory()->for(Customer::factory()->create(['email' => $email]))->create();
    }
}
