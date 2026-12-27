<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\VehicleType;
use App\Mail\AppointmentBooked;
use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Support\VehicleCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnlineBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'garage.booking_enabled' => true,
            'garage.booking_opens' => '08:00',
            'garage.booking_closes' => '17:00',
            'garage.booking_closed_days' => '7',
        ]);
    }

    public function test_the_page_is_hidden_until_booking_is_switched_on(): void
    {
        config(['garage.booking_enabled' => false]);

        $this->get('/book')->assertNotFound();
        $this->post('/book', $this->form())->assertNotFound();
    }

    public function test_a_customer_can_ask_for_a_time_without_an_account(): void
    {
        $this->get('/book')->assertOk()->assertSee('Book your car in')->assertSee('We are closed on Sunday.');

        $this->post('/book', $this->form())->assertRedirect('/book/thanks');

        $request = BookingRequest::sole();

        $this->assertSame(BookingRequest::PENDING, $request->status);
        $this->assertSame('10:00', $request->preferred_at->format('H:i'));
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Appointment::count());

        $this->get('/book/thanks')->assertOk()->assertSee('not a confirmed booking yet');
    }

    public function test_closed_days_past_dates_and_out_of_hours_times_are_refused(): void
    {
        $sunday = CarbonImmutable::today()->next('Sunday')->toDateString();

        $this->post('/book', $this->form(['date' => $sunday]))->assertSessionHasErrors('date');
        $this->post('/book', $this->form(['date' => today()->toDateString()]))->assertSessionHasErrors('date');
        $this->post('/book', $this->form(['date' => today()->addDays(90)->toDateString()]))->assertSessionHasErrors('date');
        $this->post('/book', $this->form(['time' => '17:00']))->assertSessionHasErrors('time');
        $this->post('/book', $this->form(['time' => '03:00']))->assertSessionHasErrors('time');

        $this->assertSame(0, BookingRequest::count());
    }

    public function test_a_form_filled_in_by_a_program_is_dropped_quietly(): void
    {
        $this->post('/book', $this->form(['website' => 'https://spam.example']))->assertRedirect('/book/thanks');

        $this->assertSame(0, BookingRequest::count());
    }

    public function test_accepting_a_request_for_a_new_vehicle_creates_the_customer_and_books_it(): void
    {
        Mail::fake();

        $this->post('/book', $this->form());
        $request = BookingRequest::sole();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/booking-requests')->assertOk()->assertSee('New vehicle')->assertSee('ABC1234');

        $this->actingAs($advisor)
            ->post("/booking-requests/{$request->id}/accept", ['scheduled_at' => $request->preferred_at->addHour()->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('booking-requests.index'));

        $appointment = Appointment::sole();

        $this->assertSame(AppointmentStatus::Booked, $appointment->status);
        $this->assertSame('11:00', $appointment->scheduled_at->format('H:i'));
        $this->assertSame('Amina Yusuf', $appointment->customer->name);
        $this->assertSame('ABC1234', $appointment->vehicle->registration);
        $this->assertTrue($appointment->bookedBy->is($advisor));
        $this->assertSame(BookingRequest::ACCEPTED, $request->refresh()->status);

        Mail::assertSent(AppointmentBooked::class, fn (AppointmentBooked $mail) => $mail->hasTo('amina@example.com'));
    }

    public function test_a_request_for_a_known_vehicle_goes_on_its_owners_account(): void
    {
        Mail::fake();

        $vehicle = Vehicle::factory()->create(['registration' => 'ABC1234']);

        $this->post('/book', $this->form(['name' => 'Someone Else', 'registration' => 'abc-1234']));

        $this->actingAs(User::factory()->create())
            ->post('/booking-requests/'.BookingRequest::sole()->id.'/accept', ['scheduled_at' => now()->addDays(3)->format('Y-m-d\T09:00')])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Appointment::sole()->customer->is($vehicle->customer));
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Vehicle::count());
    }

    public function test_a_new_vehicle_for_a_known_phone_number_is_added_to_that_customer(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create(['phone' => '+447700900123']);

        $this->post('/book', $this->form());

        $this->actingAs(User::factory()->create())
            ->post('/booking-requests/'.BookingRequest::sole()->id.'/accept', ['scheduled_at' => now()->addDays(3)->format('Y-m-d\T09:00')]);

        $this->assertSame(1, Customer::count());
        $this->assertSame('ABC1234', $customer->vehicles()->sole()->registration);
    }

    public function test_a_declined_request_books_nothing_and_cannot_be_accepted_later(): void
    {
        $this->post('/book', $this->form());
        $request = BookingRequest::sole();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post("/booking-requests/{$request->id}/decline")->assertRedirect();

        $this->assertSame(BookingRequest::DECLINED, $request->refresh()->status);

        $this->actingAs($advisor)
            ->post("/booking-requests/{$request->id}/accept", ['scheduled_at' => now()->addDays(3)->format('Y-m-d\T09:00')])
            ->assertStatus(409);

        $this->assertSame(0, Appointment::count());
    }

    public function test_the_booking_page_has_make_and_model_dropdowns_fed_from_the_vehicle_list(): void
    {
        VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car)->versions()->create(['name' => '1.8 Hybrid']);
        VehicleCatalogue::learn('Toyota', 'Hilux', VehicleType::Pickup);

        $this->get('/book')
            ->assertOk()
            ->assertSee('<option value="Toyota" >Toyota</option>', false)
            ->assertSee('Choose a make first')
            ->assertSee('book/models');

        $this->getJson('/book/models?make=toyota')
            ->assertOk()
            ->assertExactJson([['name' => 'Corolla'], ['name' => 'Hilux']]);

        $this->getJson('/book/models?make=Nobody')->assertOk()->assertExactJson([]);

        config(['garage.booking_enabled' => false]);

        $this->getJson('/book/models?make=toyota')->assertNotFound();
    }

    public function test_a_customer_can_type_a_vehicle_that_is_not_listed_and_it_is_learned_when_accepted(): void
    {
        Mail::fake();

        $this->post('/book', $this->form([
            'make' => '__other',
            'make_other' => 'Zastava',
            'model' => '__other',
            'model_other' => 'Yugo',
        ]))->assertRedirect('/book/thanks');

        $request = BookingRequest::sole();

        $this->assertSame('Zastava', $request->make);
        $this->assertSame('Yugo', $request->model);
        $this->assertNull(VehicleMake::named('Zastava'));

        $this->actingAs(User::factory()->create())
            ->post("/booking-requests/{$request->id}/accept", ['scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i')]);

        $this->assertNotNull(VehicleMake::named('Zastava'));

        $this->post('/book', $this->form(['make' => '__other', 'make_other' => '']))->assertSessionHasErrors('make');
    }

    public function test_technicians_cannot_handle_booking_requests(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/booking-requests')->assertForbidden();
    }

    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Amina Yusuf',
            'phone' => '+447700900123',
            'email' => 'amina@example.com',
            'registration' => 'abc 1234',
            'make' => 'Toyota',
            'model' => 'Corolla',
            'date' => CarbonImmutable::today()->next('Tuesday')->toDateString(),
            'time' => '10:00',
            'reason' => 'Full service',
            ...$overrides,
        ];
    }
}
