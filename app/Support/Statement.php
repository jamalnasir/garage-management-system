<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a customer owes right now: every invoice with a balance, oldest
 * first. Paid invoices are left off.
 */
class Statement
{
    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    private function __construct(public readonly Customer $customer, public readonly Collection $invoices) {}

    public static function for(Customer $customer): self
    {
        return new self($customer, $customer->invoices()
            ->outstanding()
            ->with('jobCard.vehicle')
            ->withSum('payments', 'amount')
            ->withSum('creditNotes', 'amount')
            ->orderBy('issued_at')
            ->get());
    }

    public function total(): int
    {
        return (int) $this->invoices->sum->balance();
    }

    public function overdue(): int
    {
        return (int) $this->invoices->filter->isOverdue()->sum->balance();
    }

    public function pdf(): Document
    {
        return Pdf::loadView('pdf.statement', ['statement' => $this])
            ->setOption('enable_font_subsetting', true);
    }
}
