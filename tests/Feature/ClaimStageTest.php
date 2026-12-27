<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimStageTest extends TestCase
{
    use RefreshDatabase;

    private function insurer(): Customer
    {
        return Customer::factory()->create(['name' => 'Harbour Mutual', 'is_insurer' => true]);
    }

    public function test_a_new_claim_starts_as_reported(): void
    {
        $advisor = User::factory()->create();
        $insurer = $this->insurer();

        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => Vehicle::factory()->create()->id, 'complaint' => 'Rear-ended', 'insurer_id' => $insurer->id, 'claim_number' => 'HM-771', 'excess' => '250'])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();

        $this->assertSame(ClaimStatus::Reported, $jobCard->claim_status);

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Reported to the insurer')->assertSee('Update the claim');
        $this->actingAs($advisor)->get("/insurers/{$insurer->id}")->assertOk()->assertSee('Reported to the insurer');

        // Taking the insurer off clears the stage; an ordinary job has none.
        $this->actingAs($advisor)->put("/job-cards/{$jobCard->number}", ['complaint' => 'Rear-ended'])->assertSessionHasNoErrors();
        $this->assertNull($jobCard->refresh()->claim_status);

        $this->actingAs($advisor)->put("/job-cards/{$jobCard->number}/claim", ['claim_status' => 'authorised', 'authorised_amount' => '100'])->assertNotFound();
    }

    public function test_the_claim_moves_through_assessment_to_an_authorised_amount(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create(['insurer_id' => $this->insurer()->id, 'claim_status' => 'reported', 'excess' => 25000]);

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/claim", ['claim_status' => 'assessment', 'assessor_name' => 'Priya Nair', 'assessor_phone' => '0300 5550144', 'assessed_on' => today()->addDays(2)->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertSame(ClaimStatus::Assessment, $jobCard->refresh()->claim_status);
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Waiting for the assessor')->assertSee('Assessor Priya Nair');

        // Authorising needs the amount.
        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/claim", ['claim_status' => 'authorised'])
            ->assertSessionHasErrorsIn('claim', 'authorised_amount');

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/claim", ['claim_status' => 'authorised', 'authorised_amount' => '1500', 'authorisation_reference' => 'AUTH-9'])
            ->assertSessionHasNoErrors();

        $jobCard->refresh();

        $this->assertSame(150000, $jobCard->authorised_amount);
        $this->assertStringContainsString('Authorised by the insurer for $1,500.00', $jobCard->events()->first()->body);

        $this->actingAs(User::factory()->technician()->create())->put("/job-cards/{$jobCard->number}/claim", ['claim_status' => 'declined'])->assertForbidden();
    }

    public function test_work_past_the_authorised_amount_is_flagged_on_the_job_and_at_invoicing(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create(['insurer_id' => $this->insurer()->id, 'claim_status' => 'authorised', 'authorised_amount' => 100000]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 90000]);

        $this->assertNull($jobCard->load('items')->overAuthorisedBy());
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}/invoice/create")->assertOk()->assertDontSee('more than the insurer authorised');

        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 30000]);

        $this->assertSame(20000, $jobCard->load('items')->overAuthorisedBy());

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('The approved work is more than the insurer authorised');
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}/invoice/create")->assertOk()->assertSee('more than the insurer authorised');

        // A warning, not a block.
        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/invoice")->assertSessionHasNoErrors();
        $this->assertNotNull($jobCard->fresh()->invoice);
    }

    public function test_invoicing_warns_when_the_claim_is_not_authorised_or_was_declined(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create(['insurer_id' => $this->insurer()->id, 'claim_status' => 'reported']);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 30000]);

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}/invoice/create")->assertOk()->assertSee('has not authorised this work yet');

        $jobCard->update(['claim_status' => 'declined']);

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}/invoice/create")->assertOk()->assertSee('The insurer declined this claim.');

        $other = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($other)->create();

        $this->actingAs($advisor)->get("/job-cards/{$other->number}/invoice/create")->assertOk()->assertDontSee('has not authorised')->assertDontSee('declined this claim');
    }
}
