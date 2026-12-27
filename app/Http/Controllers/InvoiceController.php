<?php

namespace App\Http\Controllers;

use App\Enums\Approval;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Support\InvoicePdf;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $outstanding = $request->boolean('outstanding');

        $invoices = Invoice::query()
            ->with(['customer', 'jobCard.vehicle'])
            ->withSum('payments', 'amount')
            ->withSum('creditNotes', 'amount')
            ->when($outstanding, fn ($query) => $query->outstanding())
            ->latest('issued_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('invoices.index', [
            'invoices' => $invoices,
            'outstanding' => $outstanding,
            'owed' => (int) Invoice::query()->outstanding()->withSum('payments', 'amount')->withSum('creditNotes', 'amount')->get()->sum->balance(),
        ]);
    }

    public function create(JobCard $jobCard): View|RedirectResponse
    {
        if ($jobCard->invoice) {
            return redirect()->route('invoices.show', $jobCard->invoice);
        }

        $jobCard->load(['vehicle', 'customer', 'insurer']);

        $lines = $jobCard->items()->where('approval', Approval::Approved)->get();

        return view('invoices.create', [
            'jobCard' => $jobCard,
            'lines' => $lines,
            // An insurer pays for claim work, so the owner's account discount does not apply.
            'accountDiscount' => $jobCard->isInsuranceClaim() ? 0 : $jobCard->customer->discountOn((int) $lines->sum->total),
            'pending' => $jobCard->items()->where('approval', Approval::Pending)->count(),
        ]);
    }

    public function store(Request $request, JobCard $jobCard): RedirectResponse
    {
        if ($jobCard->invoice) {
            return redirect()->route('invoices.show', $jobCard->invoice);
        }

        $validated = $request->validate([
            'discount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($jobCard->items()->where('approval', Approval::Approved)->doesntExist()) {
            return back()->withErrors(['invoice' => 'Nothing on this job card has been approved yet.']);
        }

        $invoice = Invoice::issueFor(
            $jobCard,
            $request->user(),
            Money::fromInput($validated['discount'] ?? 0),
            $validated['notes'] ?? null,
        );

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', "Invoice {$invoice->number} issued.");
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['customer', 'jobCard.vehicle', 'jobCard.customer', 'items', 'payments.receivedBy', 'creditNotes', 'issuedBy']);

        return view('invoices.show', [
            'invoice' => $invoice,
            'methods' => array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method !== PaymentMethod::Online),
            'customerLink' => CustomerInvoiceController::link($invoice),
            'sibling' => $invoice->sibling(),
        ]);
    }

    public function pdf(Invoice $invoice): Response
    {
        return InvoicePdf::make($invoice)->stream("{$invoice->number}.pdf");
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        // The two invoices of an insurance job stand or fall together.
        $invoices = collect([$invoice, $invoice->sibling()])->filter();

        if ($invoices->contains(fn (Invoice $each) => $each->payments()->exists() || $each->creditNotes()->exists())) {
            return back()->withErrors([
                'invoice' => 'An invoice with payments or credit notes cannot be cancelled. Issue a credit note instead.',
            ]);
        }

        $jobCard = $invoice->jobCard;

        $invoices->each->delete();

        $jobCard->log("Invoice {$invoice->number} cancelled.", request()->user());

        return redirect()
            ->route('job-cards.show', $jobCard)
            ->with('status', "Invoice {$invoice->number} cancelled. The estimate can be changed again.");
    }
}
