<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_an_expense_is_recorded_with_its_receipt(): void
    {
        $this->actingAs($advisor = User::factory()->create())
            ->post('/expenses', [
                'spent_on' => today()->toDateString(),
                'category' => 'rent',
                'description' => 'Workshop rent',
                'paid_to' => 'Harbour Estates',
                'amount' => '1200.00',
                'tax' => '200',
                'method' => 'bank_transfer',
                'receipt' => UploadedFile::fake()->create('rent.pdf', 40, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('expenses.index', ['month' => today()->format('Y-m')]));

        $expense = Expense::sole();

        $this->assertSame(ExpenseCategory::Rent, $expense->category);
        $this->assertSame(120000, $expense->amount);
        $this->assertSame(100000, $expense->net());
        $this->assertTrue($expense->recordedBy->is($advisor));
        Storage::disk('local')->assertExists($expense->receipt_path);

        $this->get("/expenses/{$expense->id}/receipt")->assertOk();
        $this->get('/expenses')->assertOk()->assertSee('Workshop rent')->assertSee('Receipt');
        $this->get("/expenses/{$expense->id}/edit")->assertOk();
    }

    public function test_tax_cannot_exceed_the_amount_and_the_date_cannot_be_in_the_future(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/expenses', [
                'spent_on' => today()->addDay()->toDateString(),
                'category' => 'tools',
                'description' => 'Torque wrench',
                'amount' => '50',
                'tax' => '60',
                'method' => 'card',
            ])
            ->assertSessionHasErrors(['spent_on', 'tax']);

        $this->assertSame(0, Expense::count());
    }

    public function test_removing_an_expense_deletes_its_receipt(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post('/expenses', [
            'spent_on' => today()->toDateString(), 'category' => 'tools', 'description' => 'Jack stands',
            'amount' => '80', 'method' => 'cash', 'receipt' => UploadedFile::fake()->image('slip.jpg'),
        ]);

        $expense = Expense::sole();

        $this->actingAs($advisor)->delete("/expenses/{$expense->id}")->assertRedirect();

        Storage::disk('local')->assertMissing($expense->receipt_path);
        $this->assertSame(0, Expense::count());
    }

    public function test_the_month_view_totals_by_category(): void
    {
        $this->expense('rent', 100000);
        $this->expense('tools', 5000);
        $this->expense('tools', 2500);
        $this->expense('wages', 90000, today()->subMonths(2));

        $this->actingAs(User::factory()->create())
            ->get('/expenses')
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses) => $expenses->count() === 3)
            ->assertViewHas('byCategory', fn ($totals) => $totals->all() === ['rent' => 100000, 'tools' => 7500]);

        $this->get('/expenses?month='.today()->subMonths(2)->format('Y-m'))->assertOk()->assertViewHas('expenses', fn ($expenses) => $expenses->count() === 1);
        $this->get('/expenses?month=nonsense')->assertOk();
    }

    public function test_reports_take_expenses_off_the_bottom_line_and_show_what_suppliers_are_owed(): void
    {
        $part = Part::factory()->stocked(5)->create(['cost_price' => 3000]);
        $jobCard = JobCardItem::factory()->labour()->approved()->create(['unit_price' => 20000])->jobCard;
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['part_id' => $part->id, 'quantity' => 1, 'unit_price' => 5000]);
        Invoice::issueFor($jobCard);

        $this->expense('rent', 12000, tax: 2000);

        Purchase::receive(['received_on' => today()->toDateString()], [['part_id' => $part->id, 'quantity' => 2.0, 'unit_cost' => 3000]]);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 25000
                && $summary['cost'] === 3000
                && $summary['expenses'] === 10000
                && $summary['bottom_line'] === 12000
                && $summary['payables'] === 6000);
    }

    public function test_technicians_cannot_see_expenses(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/expenses')->assertForbidden();
    }

    private function expense(string $category, int $amount, $on = null, int $tax = 0): Expense
    {
        return Expense::create([
            'spent_on' => $on ?? today(),
            'category' => $category,
            'description' => ucfirst($category),
            'amount' => $amount,
            'tax' => $tax,
            'method' => 'cash',
        ]);
    }
}
