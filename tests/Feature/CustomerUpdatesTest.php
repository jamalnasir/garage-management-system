<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Mail\EstimateReady;
use App\Mail\ReviewRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);
    }

    public function test_nothing_is_sent_while_updates_are_off_or_twilio_is_not_connected(): void
    {
        $jobCard = $this->jobCard(status: JobStatus::InProgress);

        $jobCard->moveTo(JobStatus::Ready);

        config(['garage.customer_updates' => 'sms']);
        $jobCard->moveTo(JobStatus::InProgress);
        $jobCard->moveTo(JobStatus::Ready);

        Http::assertNothingSent();
    }

    public function test_the_customer_is_texted_when_the_vehicle_is_checked_in(): void
    {
        $this->useSms();

        $vehicle = Vehicle::factory()->for(Customer::factory()->create(['phone' => '+44 7700 900123']))->create();

        $this->actingAs(User::factory()->create())
            ->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'Service'])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Accounts/AC123/Messages.json')
            && $request['To'] === '+447700900123'
            && $request['From'] === '+15005550006'
            && str_contains($request['Body'], $jobCard->number));

        $this->assertTrue($jobCard->events()->get()->contains(fn ($event) => str_contains((string) $event->body, 'sent to the customer by text message')));
    }

    public function test_the_customer_is_texted_when_the_vehicle_is_ready_with_the_invoice_link(): void
    {
        $this->useSms();

        $jobCard = $this->jobCard(status: JobStatus::QualityCheck);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create();
        Invoice::issueFor($jobCard);

        $jobCard->moveTo(JobStatus::Ready);

        Http::assertSent(fn (Request $request) => str_contains($request['Body'], 'ready for pickup')
            && str_contains($request['Body'], '/your-invoice/'));

        Http::assertSentCount(1);

        $jobCard->moveTo(JobStatus::Delivered);

        Http::assertSentCount(1);
    }

    public function test_customers_who_opted_out_or_have_a_local_number_are_not_texted(): void
    {
        $this->useSms();

        $optedOut = $this->jobCard(status: JobStatus::InProgress, customer: ['accepts_messages' => false]);
        $optedOut->moveTo(JobStatus::Ready);

        $local = $this->jobCard(status: JobStatus::InProgress, customer: ['phone' => '0300 1234567']);
        $local->moveTo(JobStatus::Ready);

        Http::assertNothingSent();
        $this->assertTrue($local->events()->get()->contains(fn ($event) => str_contains((string) $event->body, 'not a full international number')));

        config(['garage.phone_country_code' => '92']);
        $local->moveTo(JobStatus::InProgress);
        $local->moveTo(JobStatus::Ready);

        Http::assertSent(fn (Request $request) => $request['To'] === '+923001234567');
    }

    public function test_a_twilio_failure_is_logged_on_the_job_and_does_not_stop_the_work(): void
    {
        $this->useSms();

        // Replace the stub from setUp: the first one registered would win.
        Http::swap(new Factory);
        Http::fake(['api.twilio.com/*' => Http::response(['message' => 'Authenticate'], 401)]);

        $jobCard = $this->jobCard(status: JobStatus::InProgress);
        $jobCard->moveTo(JobStatus::Ready);

        $this->assertSame(JobStatus::Ready, $jobCard->refresh()->status);
        $this->assertTrue($jobCard->events()->get()->contains(fn ($event) => str_contains((string) $event->body, 'could not be sent')));
    }

    public function test_an_estimate_goes_out_by_text_when_the_customer_has_no_email(): void
    {
        $this->useSms();
        Mail::fake();

        $jobCard = $this->jobCard(customer: ['email' => null]);
        JobCardItem::factory()->for($jobCard)->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/estimate/email")
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        Http::assertSent(fn (Request $request) => str_contains($request['Body'], '/estimates/'.$jobCard->number)
            && str_contains($request['Body'], 'signature='));

        $this->assertSame(JobStatus::AwaitingApproval, $jobCard->refresh()->status);
    }

    public function test_an_estimate_goes_out_by_email_and_text_when_both_are_possible(): void
    {
        $this->useSms();
        Mail::fake();

        $jobCard = $this->jobCard(customer: ['email' => 'amina@example.com']);
        JobCardItem::factory()->for($jobCard)->create();

        $this->actingAs(User::factory()->create())->post("/job-cards/{$jobCard->number}/estimate/email");

        Mail::assertSent(EstimateReady::class, 1);
        Http::assertSentCount(1);
    }

    public function test_whatsapp_messages_use_the_approved_template_and_its_variables(): void
    {
        config([
            'garage.customer_updates' => 'whatsapp',
            'services.twilio.sid' => 'AC123',
            'services.twilio.token' => 'token',
            'services.twilio.whatsapp_from' => '+14155238886',
            'services.twilio.whatsapp_templates.ready' => 'HX999',
        ]);

        $jobCard = $this->jobCard(status: JobStatus::InProgress);
        $jobCard->moveTo(JobStatus::Ready);

        Http::assertSent(fn (Request $request) => $request['To'] === 'whatsapp:+447700900123'
            && $request['From'] === 'whatsapp:+14155238886'
            && $request['ContentSid'] === 'HX999'
            && json_decode($request['ContentVariables'], true)['3'] === $jobCard->vehicle->registration
            && ! isset($request['Body']));
    }

    public function test_a_review_is_asked_for_once_the_day_after_delivery(): void
    {
        $this->useSms();
        Mail::fake();

        config(['garage.review_url' => 'https://g.page/r/example/review']);

        $jobCard = $this->jobCard(status: JobStatus::Ready, customer: ['email' => 'amina@example.com']);
        $jobCard->moveTo(JobStatus::Delivered);

        Http::assertNothingSent();

        $this->artisan('garage:send-reminders')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travel(1)->days();

        $this->artisan('garage:send-reminders')->assertSuccessful();
        $this->artisan('garage:send-reminders')->assertSuccessful();

        Mail::assertSent(ReviewRequest::class, 1);
        Http::assertSent(fn (Request $request) => str_contains($request['Body'], 'https://g.page/r/example/review'));
        Http::assertSentCount(1);
        $this->assertNotNull($jobCard->refresh()->review_requested_at);
    }

    public function test_no_review_is_asked_for_without_a_review_link(): void
    {
        Mail::fake();

        $jobCard = $this->jobCard(status: JobStatus::Ready, customer: ['email' => 'amina@example.com']);
        $jobCard->moveTo(JobStatus::Delivered);

        $this->travel(1)->days();
        $this->artisan('garage:send-reminders');

        Mail::assertNothingSent();
        $this->assertNull($jobCard->refresh()->review_requested_at);
    }

    private function useSms(): void
    {
        config([
            'garage.customer_updates' => 'sms',
            'services.twilio.sid' => 'AC123',
            'services.twilio.token' => 'token',
            'services.twilio.from' => '+15005550006',
        ]);
    }

    private function jobCard(JobStatus $status = JobStatus::CheckedIn, array $customer = []): JobCard
    {
        $customer = Customer::factory()->create(['phone' => '+44 7700 900123', ...$customer]);

        return JobCard::factory()
            ->for(Vehicle::factory()->for($customer))
            ->status($status)
            ->create(['customer_id' => $customer->id]);
    }
}
