<?php

namespace Tests\Feature;

use App\Enums\Approval;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\CashEntry;
use App\Models\Contract;
use App\Models\ContractPlan;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ReportPeriod;
use App\Support\ServiceProfit;
use App\Support\TaxReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(int $unitCost = 1500, float $quantity = 4): Purchase
    {
        return Purchase::receive(
            ['supplier_id' => Supplier::factory()->create()->id, 'reference' => 'SI-204', 'received_on' => today()->toDateString()],
            [['part_id' => Part::factory()->create()->id, 'quantity' => $quantity, 'unit_cost' => $unitCost]],
        );
    }

    /**
     * @return list<list<string>>
     */
    private function csv($response): array
    {
        $response->assertOk();

        return array_map('str_getcsv', explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $response->streamedContent()))));
    }

    public function test_a_supplier_bill_is_paid_in_parts(): void
    {
        $advisor = User::factory()->create();
        $purchase = $this->delivery();

        $this->assertSame(6000, Purchase::owed());

        $this->actingAs($advisor)
            ->patch("/purchases/{$purchase->id}/pay", ['amount' => '25', 'paid_on' => today()->toDateString(), 'paid_by' => 'cash', 'reference' => 'First half'])
            ->assertSessionHas('status', '$25.00 paid. $35.00 is still owed.');

        $purchase->refresh();

        $this->assertFalse($purchase->isPaid());
        $this->assertNull($purchase->paid_on);
        $this->assertSame(3500, $purchase->amountOwed());
        $this->assertSame(3500, Purchase::owed());
        $this->assertSame(1, Purchase::query()->unpaid()->count());

        $this->actingAs($advisor)
            ->patch("/purchases/{$purchase->id}/pay", ['amount' => '40', 'paid_on' => today()->toDateString(), 'paid_by' => 'cash'])
            ->assertSessionHasErrors('amount');

        // Leaving the amount out clears what is left.
        $this->actingAs($advisor)
            ->patch("/purchases/{$purchase->id}/pay", ['paid_on' => today()->toDateString(), 'paid_by' => 'bank_transfer'])
            ->assertSessionHas('status', 'Bill paid in full.');

        $purchase->refresh();

        $this->assertTrue($purchase->isPaid());
        $this->assertSame(PaymentMethod::BankTransfer, $purchase->paid_by);
        $this->assertSame(0, Purchase::owed());
        $this->assertSame([2500, 3500], $purchase->payments->pluck('amount')->all());

        $this->actingAs($advisor)->get("/purchases/{$purchase->id}")->assertOk()->assertSee('First half')->assertSee('Bill paid');
        $this->actingAs($advisor)->get('/purchases')->assertOk();
    }

    public function test_only_the_owner_takes_a_supplier_payment_off_again(): void
    {
        $purchase = $this->delivery();
        $payment = $purchase->pay(['amount' => 6000, 'method' => 'cash', 'paid_on' => today()->toDateString()]);

        $this->actingAs(User::factory()->create())->delete("/purchases/{$purchase->id}/payments/{$payment->id}")->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->delete("/purchases/{$purchase->id}/payments/{$payment->id}")->assertRedirect();

        $purchase->refresh();

        $this->assertSame(6000, $purchase->amountOwed());
        $this->assertNull($purchase->paid_on);
        $this->assertSame(0, SupplierPayment::count());
    }

    public function test_sending_parts_back_after_a_part_payment_only_leaves_a_credit_once_overpaid(): void
    {
        $purchase = $this->delivery();
        $purchase->pay(['amount' => 5000, 'method' => 'cash', 'paid_on' => today()->toDateString()]);

        // One part back: 4500 billed, 5000 paid.
        $purchase->sendBack([$purchase->items()->sole()->id => 1], 'Faulty');
        $purchase->refresh();

        $this->assertSame(0, $purchase->amountOwed());
        $this->assertSame(500, $purchase->creditDue());
        $this->assertTrue($purchase->isPaid());
    }

    public function test_the_petty_cash_book_keeps_a_running_balance(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/petty-cash', ['direction' => 'out', 'happened_on' => today()->toDateString(), 'amount' => '5', 'description' => 'Tea'])
            ->assertSessionHasErrors('amount');

        $this->actingAs($advisor)
            ->post('/petty-cash', ['direction' => 'in', 'happened_on' => today()->subDays(40)->toDateString(), 'amount' => '100', 'description' => 'Float from the bank'])
            ->assertSessionHasNoErrors();

        $this->actingAs($advisor)
            ->post('/petty-cash', ['direction' => 'out', 'happened_on' => today()->toDateString(), 'amount' => '12.50', 'description' => 'Tea and milk', 'category' => 'supplies'])
            ->assertSessionHas('status', '$12.50 taken out of petty cash and recorded as an expense.');

        $this->actingAs($advisor)
            ->post('/petty-cash', ['direction' => 'out', 'happened_on' => today()->toDateString(), 'amount' => '20', 'description' => 'Paid into the bank'])
            ->assertSessionHasNoErrors();

        $this->assertSame(6750, CashEntry::balance());
        $this->assertSame(10000, CashEntry::balance(today()));

        $expense = Expense::sole();

        $this->assertSame(1250, $expense->amount);
        $this->assertSame(ExpenseCategory::Supplies, $expense->category);
        $this->assertSame(PaymentMethod::Cash, $expense->method);

        $this->actingAs($advisor)
            ->get('/petty-cash?period=today')
            ->assertOk()
            ->assertSee('Tea and milk')
            ->assertSee('Expense: Workshop supplies')
            ->assertViewHas('opening', 10000)
            ->assertViewHas('out', 3250)
            ->assertViewHas('balance', 6750)
            ->assertViewHas('entries', fn ($entries) => $entries->pluck('balance')->all() === [6750, 8750]);

        // Removing an entry takes its expense with it. Only the owner can.
        $entry = CashEntry::whereNotNull('expense_id')->sole();

        $this->actingAs($advisor)->delete("/petty-cash/{$entry->id}")->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->delete("/petty-cash/{$entry->id}")->assertRedirect('/petty-cash');

        $this->assertSame(0, Expense::count());
        $this->assertSame(8000, CashEntry::balance());

        $this->actingAs(User::factory()->technician()->create())->get('/petty-cash')->assertForbidden();
    }

    public function test_profit_is_worked_out_for_each_service(): void
    {
        $part = Part::factory()->stocked(10)->create(['cost_price' => 3000, 'sell_price' => 4500]);
        $brakes = Service::factory()->create(['name' => 'Front brake pads', 'price' => 6000, 'hours' => 1.5]);
        $brakes->parts()->attach($part, ['quantity' => 1]);
        $oil = Service::factory()->create(['name' => 'Oil change', 'price' => 2000, 'hours' => 0.5]);

        foreach ([1, 2] as $visit) {
            $jobCard = JobCard::factory()->create();
            $brakes->addTo($jobCard);

            if ($visit === 1) {
                $oil->addTo($jobCard);
                JobCardItem::factory()->labour()->for($jobCard)->create(['description' => 'Fit customer tow bar', 'quantity' => 1, 'unit_price' => 9000]);
            }

            $jobCard->items->each(function (JobCardItem $item) {
                $item->decide(Approval::Approved, 'staff');
                $item->issue();
            });

            Invoice::issueFor($jobCard->fresh());
        }

        $rows = ServiceProfit::for(ReportPeriod::preset('today'))->keyBy('name');

        $this->assertSame(['Front brake pads', 'Oil change', 'Work not from the price list'], $rows->keys()->all());

        $this->assertSame(2, $rows['Front brake pads']['jobs']);
        $this->assertSame(3.0, $rows['Front brake pads']['hours']);
        $this->assertSame(12000, $rows['Front brake pads']['labour']);
        $this->assertSame(9000, $rows['Front brake pads']['parts']);
        $this->assertSame(6000, $rows['Front brake pads']['cost']);
        $this->assertSame(15000, $rows['Front brake pads']['profit']);
        $this->assertSame(71, $rows['Front brake pads']['margin']);

        $this->assertSame(2000, $rows['Oil change']['profit']);
        $this->assertSame(9000, $rows['Work not from the price list']['labour']);
        $this->assertFalse($rows['Work not from the price list']['listed']);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertSee('Profit by service')
            ->assertSee('Front brake pads');
    }

    public function test_the_tax_report_sets_tax_charged_against_tax_paid(): void
    {
        config(['garage.tax_rate' => 10, 'garage.tax_inclusive' => false, 'garage.tax_label' => 'VAT']);

        $owner = User::factory()->owner()->create();

        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 20000]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000, 'taxable' => false]);
        $invoice = Invoice::issueFor($jobCard);

        $plan = ContractPlan::create(['name' => 'Yearly', 'price' => 10000, 'months' => 12]);
        $plan->services()->sync([Service::factory()->create()->id => ['quantity' => 1]]);
        Contract::sell($plan, Vehicle::factory()->create(), today());

        Expense::create(['spent_on' => today(), 'category' => 'tools', 'description' => 'Torque wrench', 'paid_to' => 'Tool Depot', 'amount' => 5500, 'tax' => 500, 'method' => 'card']);
        Expense::create(['spent_on' => today(), 'category' => 'rent', 'description' => 'Rent', 'amount' => 90000, 'tax' => 0, 'method' => 'bank_transfer']);

        $report = TaxReport::for(ReportPeriod::preset('today'));

        $this->assertSame(3000, $report->taxCharged());
        $this->assertSame(500, $report->taxPaid());
        $this->assertSame(2500, $report->toPay());
        $this->assertSame(2, $report->charged->count());
        $this->assertSame('Tool Depot', $report->paid->sole()['party']);

        $this->actingAs($owner)
            ->get('/reports/tax?period=today')
            ->assertOk()
            ->assertSee('VAT report')
            ->assertSee($invoice->number)
            ->assertSee('MC-00001')
            ->assertSee('Tool Depot')
            ->assertSee('To pay for the period');

        $this->actingAs(User::factory()->create())->get('/reports/tax')->assertForbidden();

        $csv = $this->csv($this->actingAs($owner)->get('/reports/export/tax?period=today'));

        $this->assertCount(4, $csv);
        $this->assertSame(['Charged', today()->toDateString(), 'Invoice', $invoice->number], array_slice($csv[1], 0, 4));
        $this->assertSame(['Paid', today()->toDateString(), 'Expense', '', 'Tool Depot', '50.00', '5.00'], $csv[3]);
    }

    public function test_a_credit_note_comes_off_the_tax_charged(): void
    {
        config(['garage.tax_rate' => 10]);

        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 20000]);
        $invoice = Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->owner()->create())
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '110', 'reason' => 'Goodwill'])
            ->assertSessionHasNoErrors();

        $report = TaxReport::for(ReportPeriod::preset('today'));

        $this->assertSame(1000, $report->taxCharged());
        $this->assertSame('Credit note', $report->charged->last()['kind']);
        $this->assertSame(-1000, $report->charged->last()['tax']);
    }

    public function test_the_new_accounting_files_download(): void
    {
        $owner = User::factory()->owner()->create();

        $purchase = $this->delivery();
        $purchase->pay(['amount' => 2500, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'reference' => 'RCPT 8']);

        CashEntry::create(['happened_on' => today()->subDays(3), 'direction' => 'in', 'amount' => 10000, 'description' => 'Float']);
        CashEntry::spend(['happened_on' => today()->toDateString(), 'amount' => 1500, 'description' => 'Stamps'], ExpenseCategory::Other);

        $plan = ContractPlan::create(['name' => 'Yearly', 'price' => 10000, 'months' => 12]);
        $plan->services()->sync([Service::factory()->create()->id => ['quantity' => 1]]);
        $contract = Contract::sell($plan, Vehicle::factory()->create(), today());

        $payments = $this->csv($this->actingAs($owner)->get('/reports/export/supplier-payments?period=today'));
        $this->assertSame([today()->toDateString(), $purchase->supplier->name, 'SI-204', today()->toDateString(), '25.00', 'Cash', 'RCPT 8'], $payments[1]);

        $cash = $this->csv($this->actingAs($owner)->get('/reports/export/cash?period=today'));
        $this->assertSame('100.00', $cash[1][4]);
        $this->assertSame([today()->toDateString(), 'Stamps', '', '15.00', '85.00', 'Other'], $cash[2]);

        $contracts = $this->csv($this->actingAs($owner)->get('/reports/export/contracts?period=today'));
        $this->assertSame($contract->number, $contracts[1][1]);
        $this->assertSame('100.00', $contracts[1][7]);

        $this->actingAs($owner)->get('/reports/export/nonsense')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/reports/export/cash')->assertForbidden();
    }
}
