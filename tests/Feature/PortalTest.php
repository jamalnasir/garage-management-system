<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\JobStatus;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Mail\PortalSignIn;
use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\PortalToken;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday, well clear of the closed Sunday.
        $this->travelTo('2027-03-10 09:00');

        config(['garage.portal_enabled' => true, 'garage.booking_enabled' => true, 'garage.booking_closed_days' => '7']);
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create(['name' => 'Fay Waelchi', 'email' => 'fay@example.test', ...$attributes]);
    }

    private function signedIn(Customer $customer): static
    {
        return $this->withSession([EnsurePortalCustomer::SESSION_KEY => $customer->id]);
    }

    public function test_the_portal_is_off_until_the_owner_turns_it_on(): void
    {
        config(['garage.portal_enabled' => false]);

        $this->get('/my/sign-in')->assertNotFound();
        $this->post('/my/sign-in', ['email' => 'fay@example.test'])->assertNotFound();
        $this->signedIn($this->customer())->get('/my')->assertNotFound();
    }

    public function test_a_customer_signs_in_with_a_one_time_link_sent_by_email(): void
    {
        Mail::fake();

        $customer = $this->customer();

        $this->get('/my')->assertRedirect('/my/sign-in');
        $this->get('/my/sign-in')->assertOk()->assertSee('Send me a sign-in link');

        $this->post('/my/sign-in', ['email' => 'FAY@example.test'])->assertRedirect('/my/sign-in')->assertSessionHas('sent');

        $url = null;
        Mail::assertSent(PortalSignIn::class, function (PortalSignIn $mail) use ($customer, &$url) {
            $url = $mail->url;

            return $mail->hasTo('fay@example.test') && $mail->customer->is($customer);
        });

        // Only a hash of the secret is stored.
        $secret = basename($url);
        $this->assertSame(hash('sha256', $secret), PortalToken::sole()->token_hash);

        $this->get($url)->assertRedirect('/my');
        $this->get('/my')->assertOk()->assertSee('Hello, Fay');

        // The link works once.
        $this->post('/my/sign-out')->assertRedirect('/my/sign-in');
        $this->get('/my')->assertRedirect('/my/sign-in');
        $this->get($url)->assertRedirect('/my/sign-in')->assertSessionHasErrors('email');
    }

    public function test_an_unknown_address_gets_the_same_answer_and_no_email(): void
    {
        Mail::fake();

        Customer::factory()->create(['email' => 'insurer@example.test', 'is_insurer' => true]);

        $this->post('/my/sign-in', ['email' => 'nobody@example.test'])->assertRedirect('/my/sign-in')->assertSessionHas('sent');
        $this->post('/my/sign-in', ['email' => 'insurer@example.test'])->assertRedirect('/my/sign-in')->assertSessionHas('sent');

        Mail::assertNothingSent();
        $this->assertSame(0, PortalToken::count());
    }

    public function test_a_link_stops_working_after_half_an_hour(): void
    {
        $url = PortalToken::issue($this->customer());

        $this->travel(31)->minutes();

        $this->get($url)->assertRedirect('/my/sign-in')->assertSessionHasErrors('email');
        $this->get('/my/enter/not-a-real-link')->assertRedirect('/my/sign-in');
    }

    public function test_the_home_page_shows_only_the_customers_own_things(): void
    {
        config(['garage.require_quality_check' => false]);

        $customer = $this->customer();
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'registration' => 'FAY 101']);

        $waiting = JobCard::factory()->status(JobStatus::AwaitingApproval)->create(['vehicle_id' => $vehicle->id]);
        JobCardItem::factory()->labour()->for($waiting)->create(['unit_price' => 9000]);

        $done = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);
        JobCardItem::factory()->labour()->approved()->for($done)->create(['description' => 'Front brake pads', 'quantity' => 1, 'unit_price' => 12000]);
        $invoice = Invoice::issueFor($done);
        $done->moveTo(JobStatus::Delivered);

        Appointment::factory()->create(['vehicle_id' => $vehicle->id, 'scheduled_at' => '2027-03-12 10:00', 'reason' => 'Tyre check']);

        // Someone else's.
        $other = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($other)->create(['quantity' => 1, 'unit_price' => 5000]);
        $theirs = Invoice::issueFor($other);

        $this->signedIn($customer)
            ->get('/my')
            ->assertOk()
            ->assertSee('Estimate for your')
            ->assertSee('Waiting for your answer on the estimate')
            ->assertSee("Invoice {$invoice->number}")
            ->assertSee('Tyre check')
            ->assertSee('FAY101')
            ->assertDontSee($theirs->number)
            ->assertDontSee($other->vehicle->registration);

        $this->signedIn($customer)->get("/my/vehicles/{$vehicle->id}")->assertOk()->assertSee('Front brake pads')->assertSee($invoice->number);
        $this->signedIn($customer)->get("/my/vehicles/{$other->vehicle_id}")->assertNotFound();

        // Estimates and invoices open on their own signed pages.
        $this->signedIn($customer)->get("/my/estimates/{$waiting->number}")->assertRedirectContains("/estimates/{$waiting->number}?");
        $this->signedIn($customer)->get("/my/invoices/{$invoice->number}")->assertRedirectContains("/your-invoice/{$invoice->number}?");
        $this->signedIn($customer)->get("/my/invoices/{$theirs->number}")->assertNotFound();
        $this->signedIn($customer)->get("/my/estimates/{$other->number}")->assertNotFound();

        $this->get($this->signedIn($customer)->get("/my/invoices/{$invoice->number}")->headers->get('Location'))->assertOk();
    }

    public function test_a_customer_asks_for_an_appointment_for_one_of_their_vehicles(): void
    {
        $customer = $this->customer(['phone' => '0300 5550123']);
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id]);

        $this->signedIn($customer)->get('/my/appointments/new')->assertOk()->assertSee($vehicle->registration);

        $this->signedIn($customer)
            ->post('/my/appointments', ['vehicle_id' => Vehicle::factory()->create()->id, 'date' => '2027-03-12', 'time' => '10:00', 'reason' => 'Service'])
            ->assertSessionHasErrors('vehicle_id');

        $this->signedIn($customer)
            ->post('/my/appointments', ['vehicle_id' => $vehicle->id, 'date' => '2027-03-14', 'time' => '10:00', 'reason' => 'Service'])
            ->assertSessionHasErrors('date');

        $this->signedIn($customer)
            ->post('/my/appointments', ['vehicle_id' => $vehicle->id, 'date' => '2027-03-12', 'time' => '10:00', 'reason' => 'Service'])
            ->assertRedirect('/my');

        $request = BookingRequest::sole();

        $this->assertSame('Fay Waelchi', $request->name);
        $this->assertSame($vehicle->registration, $request->registration);
        $this->assertSame('2027-03-12 10:00', $request->preferred_at->format('Y-m-d H:i'));

        $this->signedIn($customer)->get('/my')->assertOk()->assertSee('Waiting for us to confirm');

        // Accepting it books the customer's own vehicle, with no duplicate customer.
        $appointment = $request->accept($request->preferred_at, User::factory()->create());

        $this->assertTrue($appointment->customer->is($customer));
        $this->assertSame(1, Customer::count() - 1);
    }

    public function test_booking_from_the_portal_follows_the_online_booking_switch(): void
    {
        config(['garage.booking_enabled' => false]);

        $customer = $this->customer();
        Vehicle::factory()->create(['customer_id' => $customer->id]);

        $this->signedIn($customer)->get('/my/appointments/new')->assertNotFound();
        $this->signedIn($customer)->get('/my')->assertOk()->assertDontSee('Ask for an appointment')->assertSee('Call us to book');
    }

    public function test_a_customer_cancels_their_own_upcoming_appointment(): void
    {
        $customer = $this->customer();
        $appointment = Appointment::factory()->create(['vehicle_id' => Vehicle::factory()->create(['customer_id' => $customer->id])->id, 'scheduled_at' => '2027-03-12 10:00']);
        $theirs = Appointment::factory()->create(['scheduled_at' => '2027-03-12 11:00']);

        $this->signedIn($customer)->post("/my/appointments/{$theirs->id}/cancel")->assertNotFound();
        $this->signedIn($customer)->post("/my/appointments/{$appointment->id}/cancel")->assertRedirect('/my');

        $appointment->refresh();

        $this->assertSame(AppointmentStatus::Cancelled, $appointment->status);
        $this->assertStringContainsString('Cancelled by the customer online', $appointment->notes);
        $this->assertSame(AppointmentStatus::Booked, $theirs->refresh()->status);

        $this->signedIn($customer)->post("/my/appointments/{$appointment->id}/cancel")->assertSessionHasErrors('appointment');
    }

    public function test_a_customer_sends_a_complaint_which_staff_see_as_open(): void
    {
        $customer = $this->customer();
        $jobCard = JobCard::factory()->create(['vehicle_id' => Vehicle::factory()->create(['customer_id' => $customer->id])->id]);

        $this->signedIn($customer)->get('/my/complaint')->assertOk()->assertSee($jobCard->number);

        $this->signedIn($customer)
            ->post('/my/complaint', ['details' => 'Short', 'job_card_id' => JobCard::factory()->create()->id])
            ->assertSessionHasErrors(['details', 'job_card_id']);

        $this->signedIn($customer)
            ->post('/my/complaint', ['details' => 'The brakes still squeal after the pads were changed.', 'job_card_id' => $jobCard->id])
            ->assertRedirect('/my');

        $complaint = Complaint::sole();

        $this->assertTrue($complaint->from_customer);
        $this->assertTrue($complaint->customer->is($customer));
        $this->assertTrue($complaint->isOpen());
        $this->assertNull($complaint->recorded_by);

        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/complaints')->assertOk()->assertSee('Sent by the customer online');
        $this->actingAs($advisor)->get("/complaints/{$complaint->id}")->assertOk()->assertSee('sent by the customer online');
        $this->actingAs($advisor)->get('/')->assertOk()->assertSee('complaint is open');
    }

    public function test_the_front_desk_emails_a_customer_their_sign_in_link(): void
    {
        Mail::fake();

        $advisor = User::factory()->create();
        $customer = $this->customer();
        $noEmail = Customer::factory()->create(['email' => null]);

        $this->actingAs($advisor)->get("/customers/{$customer->id}")->assertOk()->assertSee('Email a sign-in link');
        $this->actingAs($advisor)->get("/customers/{$noEmail->id}")->assertOk()->assertDontSee('Email a sign-in link');

        $this->actingAs($advisor)->from("/customers/{$customer->id}")->post("/customers/{$customer->id}/portal-link")->assertRedirect("/customers/{$customer->id}");
        $this->actingAs($advisor)->post("/customers/{$noEmail->id}/portal-link")->assertSessionHasErrors('customer');

        Mail::assertSent(PortalSignIn::class, 1);

        $this->actingAs(User::factory()->technician()->create())->post("/customers/{$customer->id}/portal-link")->assertForbidden();
    }

    public function test_a_staff_sign_in_and_a_customer_sign_in_do_not_open_each_others_pages(): void
    {
        $customer = $this->customer();

        $this->actingAs(User::factory()->owner()->create())->get('/my')->assertRedirect('/my/sign-in');

        auth()->logout();

        $this->signedIn($customer)->get('/customers')->assertRedirect('/login');
    }

    public function test_the_sign_in_email_renders(): void
    {
        $customer = $this->customer();

        (new PortalSignIn($customer, 'https://garage.test/my/enter/abc'))
            ->assertSeeInHtml('Hello Fay Waelchi')
            ->assertSeeInHtml('https://garage.test/my/enter/abc')
            ->assertSeeInText('works once and for 30 minutes');
    }
}
