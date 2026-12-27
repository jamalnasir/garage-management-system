<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Support\Statement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Insurance companies. They are stored alongside customers, because an
 * insurer is invoiced and sent statements like any account customer, but
 * they have their own screens: staff think of them as a different thing.
 */
class InsurerController extends Controller
{
    public function index(): View
    {
        $insurers = Customer::query()->insurers()->orderBy('name')->get();

        $open = JobCard::query()
            ->open()
            ->whereIn('insurer_id', $insurers->modelKeys())
            ->selectRaw('insurer_id, count(*) as claims')
            ->groupBy('insurer_id')
            ->pluck('claims', 'insurer_id');

        $owed = Invoice::query()
            ->outstanding()
            ->whereIn('customer_id', $insurers->modelKeys())
            ->withSum('payments', 'amount')
            ->withSum('creditNotes', 'amount')
            ->get()
            ->groupBy('customer_id');

        return view('insurers.index', [
            'insurers' => $insurers,
            'open' => $open,
            'owed' => $owed->map(fn ($invoices) => (int) $invoices->sum->balance()),
            'overdue' => $owed->map(fn ($invoices) => (int) $invoices->filter->isOverdue()->sum->balance()),
        ]);
    }

    public function create(): View
    {
        return view('insurers.create', ['insurer' => new Customer(['payment_terms_days' => 30])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $insurer = new Customer($this->validated($request));
        $insurer->is_insurer = true;
        $insurer->accepts_messages = false;
        $insurer->save();

        return redirect()->route('insurers.show', $insurer)->with('status', "{$insurer->name} added. It can now be chosen on a job card.");
    }

    public function show(Customer $insurer): View
    {
        $this->ensureInsurer($insurer);

        $claims = JobCard::query()
            ->where('insurer_id', $insurer->id)
            ->with(['vehicle', 'customer', 'invoice.payments', 'invoice.creditNotes'])
            ->latest()
            ->paginate(20);

        return view('insurers.show', [
            'insurer' => $insurer,
            'claims' => $claims,
            'statement' => Statement::for($insurer),
            'openClaims' => JobCard::query()->open()->where('insurer_id', $insurer->id)->count(),
        ]);
    }

    public function edit(Customer $insurer): View
    {
        $this->ensureInsurer($insurer);

        return view('insurers.edit', ['insurer' => $insurer]);
    }

    public function update(Request $request, Customer $insurer): RedirectResponse
    {
        $this->ensureInsurer($insurer);

        $insurer->update($this->validated($request));

        return redirect()->route('insurers.show', $insurer)->with('status', 'Insurer updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:40'],
            'payment_terms_days' => ['required', 'integer', 'min:1', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], attributes: [
            'name' => 'company name',
            'phone' => 'claims phone',
            'email' => 'claims email',
            'payment_terms_days' => 'days to pay',
        ]);
    }

    private function ensureInsurer(Customer $customer): void
    {
        abort_unless($customer->is_insurer, 404);
    }
}
