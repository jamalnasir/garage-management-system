<?php

namespace App\Http\Controllers;

use App\Models\CashEntry;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Support\ReportPeriod;
use App\Support\TaxReport;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV files for the accountant, one per kind of record, covering the
 * period chosen on the Reports page. Amounts are plain decimals so any
 * spreadsheet or accounting package can read them.
 */
class ExportController extends Controller
{
    public function __invoke(Request $request, string $dataset): StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        [$headings, $rows] = match ($dataset) {
            'sales' => $this->sales($period),
            'payments' => $this->payments($period),
            'purchases' => $this->purchases($period),
            'expenses' => $this->expenses($period),
            'contracts' => $this->contracts($period),
            'supplier-payments' => $this->supplierPayments($period),
            'cash' => $this->cash($period),
            'tax' => $this->tax($period),
            default => abort(404),
        };

        $filename = "{$dataset}-{$period->from->format('Y-m-d')}-to-{$period->to->format('Y-m-d')}.csv";

        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');

            // A byte-order mark makes Excel read the file as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);

            foreach ($rows() as $row) {
                fputcsv($out, array_map($this->safe(...), $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function sales(ReportPeriod $period): array
    {
        return [
            ['Type', 'Number', 'Date', 'Due', 'Customer', 'Customer tax number', 'Vehicle', 'Net', 'Tax', 'Total', 'Against invoice', 'Reason'],
            function () use ($period) {
                foreach (Invoice::query()->sales()->whereBetween('issued_at', [$period->from, $period->to])->with(['customer', 'jobCard.vehicle'])->orderBy('issued_at')->lazy() as $invoice) {
                    yield ['Invoice', $invoice->number, $invoice->issued_at->toDateString(), $invoice->due_on?->toDateString(), $invoice->customer->name, $invoice->customer->tax_number,
                        $invoice->jobCard->vehicle->registration, $this->decimal($invoice->net()), $this->decimal($invoice->tax), $this->decimal($invoice->total), '', ''];
                }

                foreach (CreditNote::query()->whereBetween('issued_at', [$period->from, $period->to])->with(['invoice.customer', 'invoice.jobCard.vehicle'])->orderBy('issued_at')->lazy() as $credit) {
                    yield ['Credit note', $credit->number, $credit->issued_at->toDateString(), '', $credit->invoice->customer->name, $credit->invoice->customer->tax_number,
                        $credit->invoice->jobCard->vehicle->registration, $this->decimal(-$credit->net()), $this->decimal(-$credit->tax), $this->decimal(-$credit->amount), $credit->invoice->number, $credit->reason];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function payments(ReportPeriod $period): array
    {
        return [
            ['Date', 'Amount', 'Method', 'Reference', 'Invoice', 'Job card', 'Contract', 'Customer'],
            function () use ($period) {
                foreach (Payment::query()->whereBetween('paid_at', [$period->from, $period->to])->with(['invoice.customer', 'jobCard.customer', 'contract.customer'])->orderBy('paid_at')->lazy() as $payment) {
                    yield [$payment->paid_at->toDateString(), $this->decimal($payment->amount), $payment->method->label(), $payment->reference,
                        $payment->invoice?->number, $payment->jobCard?->number, $payment->contract?->number, ($payment->invoice ?? $payment->jobCard ?? $payment->contract)?->customer->name];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function purchases(ReportPeriod $period): array
    {
        return [
            ['Received', 'Supplier', 'Supplier invoice', 'Order', 'Total', 'Paid on', 'Paid by'],
            function () use ($period) {
                foreach (Purchase::query()->whereDate('received_on', '>=', $period->from)->whereDate('received_on', '<=', $period->to)->with(['supplier', 'purchaseOrder'])->orderBy('received_on')->lazy() as $purchase) {
                    yield [$purchase->received_on->toDateString(), $purchase->supplier?->name, $purchase->reference, $purchase->purchaseOrder?->number,
                        $this->decimal($purchase->total - $purchase->credited), $purchase->paid_on?->toDateString(), $purchase->paid_by?->label()];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function expenses(ReportPeriod $period): array
    {
        return [
            ['Date', 'Category', 'Description', 'Paid to', 'Net', 'Tax', 'Total', 'Method'],
            function () use ($period) {
                foreach (Expense::query()->whereDate('spent_on', '>=', $period->from)->whereDate('spent_on', '<=', $period->to)->orderBy('spent_on')->lazy() as $expense) {
                    yield [$expense->spent_on->toDateString(), $expense->category->label(), $expense->description, $expense->paid_to,
                        $this->decimal($expense->net()), $this->decimal($expense->tax), $this->decimal($expense->amount), $expense->method->label()];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function contracts(ReportPeriod $period): array
    {
        return [
            ['Sold on', 'Contract', 'Customer', 'Registration', 'Plan', 'Starts', 'Ends', 'Price', 'Tax', 'Total', 'Paid', 'State'],
            function () use ($period) {
                foreach (Contract::query()->whereBetween('created_at', [$period->from, $period->to])->with(['customer', 'vehicle', 'payments'])->orderBy('id')->lazy() as $contract) {
                    yield [$contract->created_at->toDateString(), $contract->number, $contract->customer->name, $contract->vehicle->registration, $contract->name,
                        $contract->starts_on->toDateString(), $contract->ends_on->toDateString(), $this->decimal($contract->price), $this->decimal($contract->tax),
                        $this->decimal($contract->total), $this->decimal($contract->paid()), $contract->state()];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function supplierPayments(ReportPeriod $period): array
    {
        return [
            ['Paid on', 'Supplier', 'Supplier invoice', 'Delivery of', 'Amount', 'Method', 'Reference'],
            function () use ($period) {
                foreach (SupplierPayment::query()->whereDate('paid_on', '>=', $period->from)->whereDate('paid_on', '<=', $period->to)->with('purchase.supplier')->orderBy('paid_on')->orderBy('id')->lazy() as $payment) {
                    yield [$payment->paid_on->toDateString(), $payment->purchase->supplier?->name, $payment->purchase->reference, $payment->purchase->received_on->toDateString(),
                        $this->decimal($payment->amount), $payment->method->label(), $payment->reference];
                }
            },
        ];
    }

    /**
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function cash(ReportPeriod $period): array
    {
        return [
            ['Date', 'Details', 'In', 'Out', 'Balance', 'Expense category'],
            function () use ($period) {
                $balance = CashEntry::balance($period->from);

                yield [$period->from->toDateString(), 'In the tin at the start of the period', '', '', $this->decimal($balance), ''];

                foreach (CashEntry::query()->whereDate('happened_on', '>=', $period->from)->whereDate('happened_on', '<=', $period->to)->with('expense')->orderBy('happened_on')->orderBy('id')->lazy() as $entry) {
                    $balance += $entry->signed();

                    yield [$entry->happened_on->toDateString(), $entry->description, $entry->isOut() ? '' : $this->decimal($entry->amount),
                        $entry->isOut() ? $this->decimal($entry->amount) : '', $this->decimal($balance), $entry->expense?->category->label()];
                }
            },
        ];
    }

    /**
     * Every document behind the tax report, charged then paid.
     *
     * @return array{0: list<string>, 1: Closure(): iterable<list<mixed>>}
     */
    private function tax(ReportPeriod $period): array
    {
        return [
            ['Side', 'Date', 'Document', 'Number', 'Customer or paid to', 'Before tax', 'Tax'],
            function () use ($period) {
                $report = TaxReport::for($period);

                foreach (['Charged' => $report->charged, 'Paid' => $report->paid] as $side => $lines) {
                    foreach ($lines as $line) {
                        yield [$side, $line['date']->toDateString(), $line['kind'], $line['number'], $line['party'], $this->decimal($line['net']), $this->decimal($line['tax'])];
                    }
                }
            },
        ];
    }

    private function decimal(int $amount): string
    {
        return number_format($amount / 100, 2, '.', '');
    }

    /**
     * Stop a spreadsheet from running text typed by a user as a formula.
     */
    private function safe(mixed $value): mixed
    {
        // A plain number such as -12.50 is left alone; anything else that
        // starts like a formula is turned into text.
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^-?\d+([.,]\d+)?$/', $value)
            ? "'".$value
            : $value;
    }
}
