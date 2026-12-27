<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Tax charged to customers against tax paid on expenses, for a period,
 * with every document behind the figures.
 */
class TaxReport
{
    /**
     * @param  Collection<int, array{date: CarbonInterface, kind: string, number: ?string, party: ?string, net: int, tax: int, url: ?string}>  $charged
     * @param  Collection<int, array{date: CarbonInterface, kind: string, number: ?string, party: ?string, net: int, tax: int, url: ?string}>  $paid
     */
    private function __construct(
        public readonly ReportPeriod $period,
        public readonly Collection $charged,
        public readonly Collection $paid,
    ) {}

    public static function for(ReportPeriod $period): self
    {
        $invoices = Invoice::query()
            ->sales()
            ->whereBetween('issued_at', [$period->from, $period->to])
            ->with('customer')
            ->get()
            ->map(fn (Invoice $invoice) => [
                'date' => $invoice->issued_at,
                'kind' => 'Invoice',
                'number' => $invoice->number,
                'party' => $invoice->customer->name,
                'net' => $invoice->net(),
                'tax' => $invoice->tax,
                'url' => route('invoices.show', $invoice),
            ]);

        $credits = CreditNote::query()
            ->whereBetween('issued_at', [$period->from, $period->to])
            ->with('invoice.customer')
            ->get()
            ->map(fn (CreditNote $credit) => [
                'date' => $credit->issued_at,
                'kind' => 'Credit note',
                'number' => $credit->number,
                'party' => $credit->invoice->customer->name,
                'net' => -$credit->net(),
                'tax' => -$credit->tax,
                'url' => route('invoices.show', $credit->invoice),
            ]);

        $contracts = Contract::query()
            // A cancelled contract still counts if money was kept for it.
            ->where(fn ($query) => $query->whereNull('cancelled_at')->orWhereHas('payments'))
            ->whereBetween('created_at', [$period->from, $period->to])
            ->with('customer')
            ->get()
            ->map(fn (Contract $contract) => [
                'date' => $contract->created_at,
                'kind' => 'Contract',
                'number' => $contract->number,
                'party' => $contract->customer->name,
                'net' => $contract->price,
                'tax' => $contract->tax,
                'url' => route('contracts.show', $contract),
            ]);

        $expenses = Expense::query()
            ->where('tax', '>', 0)
            ->whereDate('spent_on', '>=', $period->from)
            ->whereDate('spent_on', '<=', $period->to)
            ->get()
            ->map(fn (Expense $expense) => [
                'date' => $expense->spent_on,
                'kind' => 'Expense',
                'number' => null,
                'party' => $expense->paid_to ?: $expense->description,
                'net' => $expense->net(),
                'tax' => $expense->tax,
                'url' => route('expenses.edit', $expense),
            ]);

        return new self(
            $period,
            $invoices->concat($credits)->concat($contracts)->sortBy('date')->values(),
            $expenses->sortBy('date')->values(),
        );
    }

    public function taxCharged(): int
    {
        return (int) $this->charged->sum('tax');
    }

    public function taxPaid(): int
    {
        return (int) $this->paid->sum('tax');
    }

    /**
     * What is owed to the tax office; negative when it owes the garage.
     */
    public function toPay(): int
    {
        return $this->taxCharged() - $this->taxPaid();
    }

    /**
     * Sales on which tax was charged, and sales on which none was.
     *
     * @return array{taxed: int, untaxed: int}
     */
    public function sales(): array
    {
        return [
            'taxed' => (int) $this->charged->filter(fn (array $line) => $line['tax'] !== 0)->sum('net'),
            'untaxed' => (int) $this->charged->filter(fn (array $line) => $line['tax'] === 0)->sum('net'),
        ];
    }

    /**
     * Month by month, for periods that span more than one.
     *
     * @return Collection<string, array{label: string, charged: int, paid: int}>
     */
    public function months(): Collection
    {
        $key = fn (array $line) => $line['date']->format('Y-m');
        $charged = $this->charged->groupBy($key)->map->sum('tax');
        $paid = $this->paid->groupBy($key)->map->sum('tax');

        return $charged->keys()->merge($paid->keys())->unique()->sort()->mapWithKeys(fn (string $month) => [$month => [
            'label' => CarbonImmutable::createFromFormat('!Y-m', $month)->format('F Y'),
            'charged' => (int) ($charged[$month] ?? 0),
            'paid' => (int) ($paid[$month] ?? 0),
        ]]);
    }
}
