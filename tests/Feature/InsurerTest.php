<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsurerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_insurer_is_added_from_its_own_screen(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/insurers')->assertOk()->assertSee('No insurers yet');
        $this->actingAs($advisor)->get('/insurers/create')->assertOk();

        $this->actingAs($advisor)
            ->post('/insurers', [
                'name' => 'Northern Mutual',
                'phone' => '+44 20 7946 0000',
                'email' => 'claims@northern-mutual.test',
                'payment_terms_days' => '45',
            ])
            ->assertSessionHasNoErrors();

        $insurer = Customer::sole();

        $this->assertTrue($insurer->is_insurer);
        $this->assertSame(45, $insurer->payment_terms_days);
        $this->assertFalse($insurer->accepts_messages);

        $this->actingAs($advisor)->get('/insurers')->assertOk()->assertSee('Northern Mutual');
        $this->actingAs($advisor)->get("/insurers/{$insurer->id}/edit")->assertOk();

        $this->actingAs($advisor)
            ->put("/insurers/{$insurer->id}", ['name' => 'Northern Mutual plc', 'phone' => '1', 'payment_terms_days' => '30'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Northern Mutual plc', $insurer->refresh()->name);
        $this->assertTrue($insurer->is_insurer);
    }

    public function test_an_insurer_needs_payment_terms(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/insurers', ['name' => 'Northern Mutual', 'phone' => '1'])
            ->assertSessionHasErrors('payment_terms_days');
    }

    public function test_insurers_are_kept_out_of_the_customer_list_and_cannot_be_made_from_the_customer_form(): void
    {
        $insurer = Customer::factory()->create(['is_insurer' => true, 'name' => 'Northern Mutual']);
        $customer = Customer::factory()->create(['name' => 'Amina Yusuf']);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/customers')->assertOk()->assertSee('Amina Yusuf')->assertDontSee('Northern Mutual');
        $this->actingAs($advisor)->get("/customers/{$insurer->id}")->assertRedirect(route('insurers.show', $insurer));
        $this->actingAs($advisor)->get("/customers/{$insurer->id}/edit")->assertRedirect(route('insurers.edit', $insurer));

        $this->actingAs($advisor)
            ->put("/customers/{$customer->id}", ['name' => 'Amina Yusuf', 'phone' => '1', 'is_insurer' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($customer->refresh()->is_insurer);

        $this->actingAs($advisor)->get("/insurers/{$customer->id}")->assertNotFound();
        $this->actingAs($advisor)->put("/insurers/{$customer->id}", ['name' => 'x', 'phone' => '1', 'payment_terms_days' => '30'])->assertNotFound();
    }

    public function test_an_insurers_page_lists_its_claims_and_what_it_owes(): void
    {
        $insurer = Customer::factory()->create(['is_insurer' => true, 'payment_terms_days' => 30, 'email' => 'claims@example.com']);

        $invoiced = JobCard::factory()->create(['insurer_id' => $insurer->id, 'claim_number' => 'CLM-100', 'excess' => 25000]);
        JobCardItem::factory()->labour()->approved()->for($invoiced)->create(['quantity' => 1, 'unit_price' => 100000]);
        Invoice::issueFor($invoiced);

        $open = JobCard::factory()->create(['insurer_id' => $insurer->id, 'claim_number' => 'CLM-200']);
        JobCard::factory()->create(['claim_number' => 'CLM-OTHER']);

        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get("/insurers/{$insurer->id}")
            ->assertOk()
            ->assertSee('CLM-100')
            ->assertSee('CLM-200')
            ->assertDontSee('CLM-OTHER')
            ->assertSee('Not invoiced yet')
            ->assertSee('Email statement')
            ->assertViewHas('openClaims', 2)
            ->assertViewHas('statement', fn ($statement) => $statement->total() === 75000);

        $this->actingAs($advisor)
            ->get('/insurers')
            ->assertOk()
            ->assertViewHas('owed', fn ($owed) => $owed[$insurer->id] === 75000)
            ->assertViewHas('open', fn ($open) => (int) $open[$insurer->id] === 2);

        $this->actingAs($advisor)->get("/job-cards/{$open->number}")->assertOk()->assertSee(route('insurers.show', $insurer));
    }

    public function test_the_job_card_form_points_to_insurers_when_none_exist(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get("/job-cards/{$jobCard->number}/edit")
            ->assertOk()
            ->assertSee('No insurers are set up yet')
            ->assertSee(route('insurers.create'));
    }

    public function test_technicians_cannot_open_insurers(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/insurers')->assertForbidden();
    }
}
