<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\User;
use App\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_open_reports(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports')->assertForbidden();
        $this->actingAs(User::factory()->technician()->create())->get('/reports')->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get('/reports')->assertOk();
    }

    public function test_sales_cost_and_profit_exclude_tax_and_count_parts_at_cost(): void
    {
        config(['garage.tax_rate' => 10]);

        $technician = User::factory()->technician()->create();
        $part = Part::factory()->stocked(5)->create(['cost_price' => 3000]);
        $jobCard = JobCard::factory()->assignedTo($technician)->create();
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['part_id' => $part->id, 'quantity' => 2, 'unit_price' => 4500]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 6000]);

        $invoice = Invoice::issueFor($jobCard, discount: 1000);
        $invoice->payments()->create(['amount' => 5000, 'method' => 'cash', 'paid_at' => now()]);
        $jobCard->moveTo(JobStatus::Delivered);

        $response = $this->actingAs(User::factory()->owner()->create())->get('/reports?period=today');

        $response->assertOk()->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 14000
            && $summary['cost'] === 6000
            && $summary['profit'] === 8000
            && $summary['margin'] == 57
            && $summary['tax'] === 1400
            && $summary['collected'] === 5000
            && $summary['invoices'] === 1);

        $response->assertViewHas('technicians', fn ($rows) => $rows->count() === 1
            && $rows[0]['name'] === $technician->name
            && $rows[0]['delivered'] === 1
            && $rows[0]['labour'] === 6000
            && $rows[0]['open'] === 0);

        $response->assertViewHas('unpaid', fn ($unpaid) => $unpaid->sole()->balance() === 10400);
        $response->assertViewHas('series', fn (array $series) => count($series) === 1 && $series[0]['amount'] === 14000);
    }

    public function test_invoices_outside_the_period_are_left_out_but_still_listed_as_unpaid(): void
    {
        $item = JobCardItem::factory()->labour()->approved()->create(['unit_price' => 9000]);

        $this->travelTo(now()->subMonths(2), fn () => Invoice::issueFor($item->jobCard));

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=month')
            ->assertOk()
            ->assertSee('No invoices were issued in this period.')
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 0 && $summary['margin'] === null)
            ->assertViewHas('unpaid', fn ($unpaid) => $unpaid->count() === 1);
    }

    public function test_a_custom_range_fills_quiet_days_with_zero(): void
    {
        $item = JobCardItem::factory()->labour()->approved()->create(['unit_price' => 5000]);
        Invoice::issueFor($item->jobCard);

        $from = now()->subDays(6)->toDateString();
        $to = now()->toDateString();

        $this->actingAs(User::factory()->owner()->create())
            ->get("/reports?from={$from}&to={$to}")
            ->assertOk()
            ->assertViewHas('series', fn (array $series) => count($series) === 7
                && $series[6]['amount'] === 5000
                && array_sum(array_column($series, 'amount')) === 5000);
    }

    public function test_a_reversed_or_oversized_range_is_tidied_up(): void
    {
        $period = ReportPeriod::fromRequest(Request::create('/reports', 'GET', ['from' => '2026-03-10', 'to' => '2026-03-01']));

        $this->assertSame('2026-03-01', $period->from->toDateString());
        $this->assertSame('2026-03-10', $period->to->toDateString());
        $this->assertNull($period->preset);

        $long = ReportPeriod::fromRequest(Request::create('/reports', 'GET', ['from' => '2020-01-01', 'to' => '2026-03-01']));

        $this->assertLessThanOrEqual(367, $long->from->diffInDays($long->to));
        $this->assertTrue($long->chartsByMonth());

        $junk = ReportPeriod::fromRequest(Request::create('/reports', 'GET', ['from' => 'not-a-date', 'to' => '2026-03-01']));

        $this->assertSame('month', $junk->preset);
    }
}
