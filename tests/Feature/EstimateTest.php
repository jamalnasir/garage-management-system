<?php

namespace Tests\Feature;

use App\Enums\Approval;
use App\Enums\JobStatus;
use App\Mail\EstimateReady;
use App\Models\Customer;
use App\Models\EstimateRevision;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Totals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EstimateTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_advisor_can_price_a_line_and_the_price_is_stored_in_minor_units(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/items", [
                'kind' => 'part',
                'description' => 'Front brake pad set',
                'quantity' => '2',
                'unit_price' => '54.50',
            ])
            ->assertSessionHasNoErrors();

        $item = $jobCard->items()->sole();

        $this->assertSame(5450, $item->unit_price);
        $this->assertSame(10900, $item->total);
        $this->assertSame(Approval::Pending, $item->approval);
    }

    public function test_technicians_cannot_change_the_estimate(): void
    {
        $technician = User::factory()->technician()->create();
        $item = JobCardItem::factory()->create();

        $this->actingAs($technician)
            ->post("/job-cards/{$item->jobCard->number}/items", [
                'kind' => 'labour', 'description' => 'Extra', 'quantity' => 1, 'unit_price' => 10,
            ])
            ->assertForbidden();

        $this->actingAs($technician)
            ->patch("/items/{$item->id}/approval", ['approval' => 'approved'])
            ->assertForbidden();
    }

    public function test_an_advisor_can_record_an_answer_given_by_phone(): void
    {
        $item = JobCardItem::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch("/items/{$item->id}/approval", ['approval' => 'approved'])
            ->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertSame(Approval::Approved, $item->approval);
        $this->assertSame(JobCardItem::VIA_STAFF, $item->decided_via);
        $this->assertNotNull($item->decided_at);
        $this->assertStringContainsString('Approved', $item->jobCard->events()->sole()->body);
    }

    public function test_changing_the_price_of_an_approved_line_asks_the_customer_again(): void
    {
        $item = JobCardItem::factory()->approved()->create(['unit_price' => 5000]);

        $this->actingAs(User::factory()->create())
            ->put("/items/{$item->id}", [
                'kind' => $item->kind->value,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => '65.00',
            ])
            ->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertSame(6500, $item->unit_price);
        $this->assertSame(Approval::Pending, $item->approval);
        $this->assertNull($item->decided_at);
    }

    public function test_emailing_the_estimate_sends_a_signed_link_and_moves_the_job_to_waiting_for_approval(): void
    {
        Mail::fake();

        $jobCard = $this->jobCardFor('amina@example.com');
        JobCardItem::factory()->count(2)->for($jobCard)->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/estimate/email")
            ->assertSessionHasNoErrors();

        Mail::assertSent(EstimateReady::class, function (EstimateReady $mail) use ($jobCard) {
            $mail->assertSeeInHtml('signature=');

            return $mail->hasTo('amina@example.com') && $mail->jobCard->is($jobCard);
        });

        $this->assertSame(JobStatus::AwaitingApproval, $jobCard->refresh()->status);
    }

    public function test_the_estimate_cannot_be_emailed_without_an_address(): void
    {
        Mail::fake();

        $jobCard = $this->jobCardFor(null);
        JobCardItem::factory()->for($jobCard)->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/estimate/email")
            ->assertSessionHasErrors('estimate');

        Mail::assertNothingSent();
    }

    public function test_the_customer_page_needs_a_valid_signature(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->get("/estimates/{$jobCard->number}")->assertForbidden();
        $this->get(URL::signedRoute('estimates.show', $jobCard).'tampered')->assertForbidden();
        $this->get(URL::temporarySignedRoute('estimates.show', now()->subMinute(), $jobCard))->assertForbidden();
        $this->get(URL::signedRoute('estimates.show', $jobCard))->assertOk();
    }

    public function test_a_customer_can_approve_and_decline_lines_without_signing_in(): void
    {
        $jobCard = JobCard::factory()->status(JobStatus::AwaitingApproval)->create();
        [$brakes, $aircon] = JobCardItem::factory()->count(2)->for($jobCard)->create();
        $url = URL::temporarySignedRoute('estimates.show', now()->addDay(), $jobCard);

        $this->get($url)->assertOk()->assertSee($brakes->description);

        $this->post($url, ['decisions' => [$brakes->id => 'approved', $aircon->id => 'declined']])
            ->assertRedirect();

        $this->assertSame(Approval::Approved, $brakes->refresh()->approval);
        $this->assertSame(JobCardItem::VIA_CUSTOMER, $brakes->decided_via);
        $this->assertSame(Approval::Declined, $aircon->refresh()->approval);
        $this->assertStringContainsString('1 approved, 1 declined', $jobCard->events()->first()->body);
        $this->assertGuest();
    }

    public function test_a_customer_cannot_answer_for_another_job_or_change_an_earlier_answer(): void
    {
        $jobCard = JobCard::factory()->create();
        $declined = JobCardItem::factory()->declined()->for($jobCard)->create();
        $someoneElses = JobCardItem::factory()->create();

        $this->post(URL::signedRoute('estimates.show', $jobCard), [
            'decisions' => [$declined->id => 'approved', $someoneElses->id => 'approved'],
        ])->assertRedirect();

        $this->assertSame(Approval::Declined, $declined->refresh()->approval);
        $this->assertSame(Approval::Pending, $someoneElses->refresh()->approval);
    }

    public function test_an_invoiced_estimate_is_locked(): void
    {
        $item = JobCardItem::factory()->approved()->create();
        Invoice::issueFor($item->jobCard);

        $this->actingAs(User::factory()->create());

        $this->post("/job-cards/{$item->jobCard->number}/items", [
            'kind' => 'labour', 'description' => 'Extra', 'quantity' => 1, 'unit_price' => 10,
        ])->assertStatus(409);

        $this->patch("/items/{$item->id}/approval", ['approval' => 'declined'])->assertStatus(409);
        $this->delete("/items/{$item->id}")->assertStatus(409);
        $this->post(URL::signedRoute('estimates.show', $item->jobCard), ['decisions' => [$item->id => 'declined']])
            ->assertStatus(409);

        $this->assertSame(Approval::Approved, $item->refresh()->approval);
    }

    private function jobCardFor(?string $email): JobCard
    {
        $customer = Customer::factory()->create(['email' => $email]);

        return JobCard::factory()
            ->for(Vehicle::factory()->for($customer))
            ->create(['customer_id' => $customer->id]);
    }

    public function test_sending_an_estimate_records_a_version_and_how_long_it_is_valid(): void
    {
        Mail::fake();
        config(['garage.estimate_valid_days' => 10]);

        $jobCard = $this->jobCardFor('amina@example.com');
        $line = JobCardItem::factory()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000]);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/estimate/email")->assertSessionHasNoErrors();

        $first = EstimateRevision::sole();

        $this->assertSame(1, $first->number);
        $this->assertSame(5000, $first->total);
        $this->assertTrue($first->valid_until->isSameDay(today()->addDays(10)));
        $this->assertSame('amina@example.com', $first->sent_to);

        Mail::assertSent(EstimateReady::class, fn (EstimateReady $mail) => $mail->assertSeeInHtml('These prices hold until '.today()->addDays(10)->format('j F Y')) === $mail);

        // The same lines again only renew it. Changed lines make a new version.
        $this->travel(3)->days();
        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/estimate/email");

        $this->assertSame(1, EstimateRevision::count());
        $this->assertTrue($first->refresh()->valid_until->isSameDay(today()->addDays(10)));

        $line->update(['unit_price' => 6500]);

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Changed since it was sent');

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/estimate/email");

        $second = EstimateRevision::latest('number')->first();

        $this->assertSame(2, $second->number);
        $this->assertSame(6500, $second->total);
        $this->assertSame(5000, $first->refresh()->total);

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Revision 2 sent')
            ->assertSee('Versions sent to the customer (2)')
            ->assertDontSee('Changed since it was sent');
    }

    public function test_an_estimate_that_has_run_out_cannot_be_approved_online(): void
    {
        Mail::fake();

        $jobCard = $this->jobCardFor('amina@example.com');
        $line = JobCardItem::factory()->for($jobCard)->create();

        $this->actingAs(User::factory()->create())->post("/job-cards/{$jobCard->number}/estimate/email");
        auth()->logout();

        $link = EstimateReady::link($jobCard);

        $this->get($link)->assertOk()->assertSee('These prices hold until')->assertSee('Send my answer');

        $this->travel(config('garage.estimate_valid_days') + 1)->days();

        $this->get($link)->assertOk()->assertSee('This estimate ran out on')->assertDontSee('Send my answer');
        $this->post($link, ['decisions' => [$line->id => 'approved']])->assertStatus(409);

        $this->assertSame(Approval::Pending, $line->refresh()->approval);

        // Staff can still record an answer given by phone, and sending again renews it.
        $this->actingAs($advisor = User::factory()->create())
            ->get("/job-cards/{$jobCard->number}")
            ->assertSee('Ran out');

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/estimate/email");
        auth()->logout();

        $this->get(EstimateReady::link($jobCard))->assertOk()->assertSee('Send my answer');
    }

    public function test_a_proforma_invoice_is_a_pdf_of_the_estimate_without_declined_lines(): void
    {
        config(['garage.tax_rate' => 10.0]);

        $jobCard = $this->jobCardFor('amina@example.com');
        JobCardItem::factory()->for($jobCard)->create(['quantity' => 2, 'unit_price' => 5000]);
        JobCardItem::factory()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 9900])->decide(Approval::Declined, JobCardItem::VIA_STAFF);

        $totals = Totals::of($jobCard->items()->where('approval', '!=', Approval::Declined)->get());

        $this->assertSame(10000, $totals->subtotal);
        $this->assertSame(1000, $totals->tax);
        $this->assertSame(11000, $totals->total);

        $response = $this->actingAs(User::factory()->create())->get("/job-cards/{$jobCard->number}/proforma");

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->assertSame(0, Invoice::count());

        auth()->logout();

        $this->get("/estimates/{$jobCard->number}/proforma")->assertForbidden();
        $this->get(URL::temporarySignedRoute('estimates.proforma', now()->addDay(), $jobCard))->assertOk();
        $this->get(EstimateReady::link($jobCard))->assertOk()->assertSee('Download a proforma invoice');
    }

    public function test_a_proforma_needs_something_on_the_estimate(): void
    {
        $jobCard = $this->jobCardFor('amina@example.com');

        $this->actingAs(User::factory()->create())
            ->from("/job-cards/{$jobCard->number}")
            ->get("/job-cards/{$jobCard->number}/proforma")
            ->assertRedirect("/job-cards/{$jobCard->number}")
            ->assertSessionHasErrors('estimate');
    }
}
