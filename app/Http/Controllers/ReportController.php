<?php

namespace App\Http\Controllers;

use App\Enums\ItemKind;
use App\Enums\JobStatus;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\ReportPeriod;
use App\Support\ServiceProfit;
use App\Support\Turnaround;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request);

        $invoices = $this->invoices($period);
        $payments = Payment::query()->whereBetween('paid_at', [$period->from, $period->to])->get();
        $expenses = $this->expenses($period);
        $credits = CreditNote::query()->whereBetween('issued_at', [$period->from, $period->to])->get();

        $totals = $this->totals($invoices, $credits, $payments, $expenses);
        $before = $this->totals(
            $this->invoices($period->previous()),
            CreditNote::query()->whereBetween('issued_at', [$period->previous()->from, $period->previous()->to])->get(),
            Payment::query()->whereBetween('paid_at', [$period->previous()->from, $period->previous()->to])->get(),
            $this->expenses($period->previous()),
        );

        $unpaid = Invoice::query()
            ->outstanding()
            ->with(['customer', 'jobCard.vehicle'])
            ->withSum('payments', 'amount')
            ->withSum('creditNotes', 'amount')
            ->orderBy('issued_at')
            ->get();

        return view('reports.index', [
            'period' => $period,
            'summary' => [
                ...$totals,
                'tax' => $invoices->sum('tax') - $credits->sum('tax'),
                'taxable' => $invoices->sum('taxable') - $credits->sum('taxable'),
                'exempt' => $totals['sales'] - ($invoices->sum('taxable') - $credits->sum('taxable')),
                'credited' => $credits->sum(fn (CreditNote $credit) => $credit->net()),
                'payables' => Purchase::owed(),
                'warranty_returns' => JobCard::query()
                    ->whereNotNull('warranty_invoice_id')
                    ->whereBetween('created_at', [$period->from, $period->to])
                    ->count(),
            ],
            'change' => [
                'sales' => $this->change($totals['sales'], $before['sales']),
                'profit' => $this->change($totals['profit'], $before['profit']),
                'collected' => $this->change($totals['collected'], $before['collected']),
                'bottom_line' => $this->change($totals['bottom_line'], $before['bottom_line']),
            ],
            'series' => $this->salesSeries($period, $invoices),
            'takings' => $payments->groupBy(fn (Payment $payment) => $payment->method->value)->map->sum('amount')->sortDesc(),
            'mix' => [
                'labour' => (int) $invoices->sum('labour_total'),
                'parts' => (int) $invoices->sum('parts_total'),
            ],
            'bestSellers' => $this->bestSellers($period),
            'workshop' => $this->workshop($period),
            'serviceProfit' => ServiceProfit::for($period),
            'turnaround' => Turnaround::for($period),
            'contracts' => $this->contracts($period),
            'jobs' => $invoices->sortByDesc('issued_at')->values(),
            'technicians' => $this->technicianOutput($period, $invoices),
            'unpaid' => $unpaid,
            'ageing' => $this->ageing($unpaid),
            'expensesByCategory' => $expenses
                ->groupBy(fn (Expense $expense) => $expense->category->value)
                ->map(fn (Collection $group) => (int) $group->sum(fn (Expense $expense) => $expense->net()))
                ->sortDesc(),
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    private function invoices(ReportPeriod $period): Collection
    {
        return Invoice::query()
            ->sales()
            ->whereBetween('issued_at', [$period->from, $period->to])
            ->with(['customer', 'jobCard.vehicle'])
            ->withSum('items as parts_cost', 'cost')
            ->withSum(['items as labour_total' => fn ($query) => $query->where('kind', ItemKind::Labour)], 'total')
            ->withSum(['items as parts_total' => fn ($query) => $query->where('kind', ItemKind::Part)], 'total')
            ->withSum('items as hours_billed', 'hours')
            ->orderBy('issued_at')
            ->get();
    }

    /**
     * @return Collection<int, Expense>
     */
    private function expenses(ReportPeriod $period): Collection
    {
        return Expense::query()
            ->whereDate('spent_on', '>=', $period->from)
            ->whereDate('spent_on', '<=', $period->to)
            ->get();
    }

    /**
     * The headline figures for one period. Credit notes come off sales in
     * the period they are issued.
     *
     * @return array{sales: int, cost: int, profit: int, margin: float|null, collected: int, expenses: int, bottom_line: int, invoices: int, average: int}
     */
    private function totals(Collection $invoices, Collection $credits, Collection $payments, Collection $expenses): array
    {
        $sales = $invoices->sum(fn (Invoice $invoice) => $invoice->net()) - $credits->sum(fn (CreditNote $credit) => $credit->net());
        $cost = (int) $invoices->sum('parts_cost');
        $overheads = (int) $expenses->sum(fn (Expense $expense) => $expense->net());

        return [
            'sales' => $sales,
            'cost' => $cost,
            'profit' => $sales - $cost,
            'margin' => $sales > 0 ? round(($sales - $cost) / $sales * 100) : null,
            'collected' => (int) $payments->sum('amount'),
            'expenses' => $overheads,
            'bottom_line' => $sales - $cost - $overheads,
            'invoices' => $invoices->count(),
            'average' => $invoices->count() > 0 ? (int) round($sales / $invoices->count()) : 0,
        ];
    }

    /**
     * Percentage change on the period before, or null when there is
     * nothing to compare with.
     */
    private function change(int $now, int $before): ?int
    {
        if ($before <= 0) {
            return null;
        }

        return (int) round(($now - $before) / $before * 100);
    }

    /**
     * Sales before tax for each day (or month) of the period.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return list<array{label: string, amount: int}>
     */
    private function salesSeries(ReportPeriod $period, Collection $invoices): array
    {
        $totals = $invoices
            ->groupBy(fn (Invoice $invoice) => $period->bucketKey($invoice->issued_at))
            ->map(fn (Collection $day) => $day->sum(fn (Invoice $invoice) => $invoice->net()));

        return collect($period->buckets())
            ->map(fn (string $label, string $key) => ['label' => $label, 'amount' => (int) ($totals[$key] ?? 0)])
            ->values()
            ->all();
    }

    /**
     * The services and parts that brought in the most in the period.
     *
     * @return Collection<int, object{description: string, kind: string, quantity: float, total: int}>
     */
    private function bestSellers(ReportPeriod $period): Collection
    {
        return InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.kind', '!=', Invoice::EXCESS)
            ->whereBetween('invoices.issued_at', [$period->from, $period->to])
            ->groupBy('invoice_items.description', 'invoice_items.kind')
            ->selectRaw('invoice_items.description, invoice_items.kind, sum(invoice_items.quantity) as quantity, sum(invoice_items.total) as total')
            ->orderByDesc('total')
            ->limit(8)
            ->toBase()
            ->get();
    }

    /**
     * How the workshop itself did: vehicles handed back and how long they
     * were in for.
     *
     * @return array{delivered: int, days: float|null, open: int, late: int}
     */
    private function workshop(ReportPeriod $period): array
    {
        $delivered = JobCard::query()
            ->where('status', JobStatus::Delivered)
            ->whereBetween('closed_at', [$period->from, $period->to])
            ->get(['created_at', 'closed_at']);

        $open = JobCard::query()->open()->get(['status', 'promised_at']);

        return [
            'delivered' => $delivered->count(),
            'days' => $delivered->isEmpty() ? null : round($delivered->avg(fn (JobCard $job) => $job->created_at->diffInHours($job->closed_at) / 24), 1),
            'open' => $open->count(),
            'late' => $open->filter(fn (JobCard $job) => $job->promised_at?->isPast())->count(),
        ];
    }

    /**
     * Maintenance contracts sold in the period. They are paid for up
     * front and never invoiced, so they are reported beside sales.
     *
     * @return array{sold: int, price: int, tax: int, paid: int}
     */
    private function contracts(ReportPeriod $period): array
    {
        $sold = Contract::query()
            // A cancelled contract still counts if money was kept for it.
            ->where(fn ($query) => $query->whereNull('cancelled_at')->orWhereHas('payments'))
            ->whereBetween('created_at', [$period->from, $period->to])
            ->withSum('payments', 'amount')
            ->get();

        return [
            'sold' => $sold->count(),
            'price' => (int) $sold->sum('price'),
            'tax' => (int) $sold->sum('tax'),
            'paid' => (int) $sold->sum('payments_sum_amount'),
        ];
    }

    /**
     * Money owed, grouped by how long past its due date it is.
     *
     * @param  Collection<int, Invoice>  $unpaid
     * @return array<string, int>
     */
    private function ageing(Collection $unpaid): array
    {
        $buckets = ['Not yet due' => 0, '1 to 30 days late' => 0, '31 to 60 days late' => 0, 'Over 60 days late' => 0];

        foreach ($unpaid as $invoice) {
            $late = $invoice->due_on ? (int) $invoice->due_on->diffInDays(today(), absolute: false) : 0;

            $bucket = match (true) {
                $late <= 0 => 'Not yet due',
                $late <= 30 => '1 to 30 days late',
                $late <= 60 => '31 to 60 days late',
                default => 'Over 60 days late',
            };

            $buckets[$bucket] += $invoice->balance();
        }

        return $buckets;
    }

    /**
     * What each technician finished and billed in the period, and what
     * they have on their bench right now.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<int, array{name: string, delivered: int, labour: int, open: int, worked: int, billed: float}>
     */
    private function technicianOutput(ReportPeriod $period, Collection $invoices): Collection
    {
        $delivered = JobCard::query()
            ->where('status', JobStatus::Delivered)
            ->whereBetween('closed_at', [$period->from, $period->to])
            ->selectRaw('technician_id, count(*) as jobs')
            ->groupBy('technician_id')
            ->pluck('jobs', 'technician_id');

        $open = JobCard::query()
            ->open()
            ->selectRaw('technician_id, count(*) as jobs')
            ->groupBy('technician_id')
            ->pluck('jobs', 'technician_id');

        $byTechnician = $invoices->groupBy(fn (Invoice $invoice) => $invoice->jobCard->technician_id);
        $labour = $byTechnician->map->sum('labour_total');
        $hoursBilled = $byTechnician->map->sum('hours_billed');

        $minutesWorked = TimeEntry::query()
            ->whereNotNull('minutes')
            ->whereBetween('started_at', [$period->from, $period->to])
            ->selectRaw('user_id, sum(minutes) as minutes')
            ->groupBy('user_id')
            ->pluck('minutes', 'user_id');

        return User::query()
            ->technicians()
            ->orderBy('name')
            ->get()
            ->map(fn (User $technician) => [
                'name' => $technician->name,
                'delivered' => (int) ($delivered[$technician->id] ?? 0),
                'labour' => (int) ($labour[$technician->id] ?? 0),
                'open' => (int) ($open[$technician->id] ?? 0),
                'worked' => (int) ($minutesWorked[$technician->id] ?? 0),
                'billed' => (float) ($hoursBilled[$technician->id] ?? 0),
            ])
            ->filter(fn (array $row) => $row['delivered'] || $row['labour'] || $row['open'] || $row['worked'])
            ->sortByDesc('labour')
            ->values();
    }
}
