<?php

namespace App\Http\Controllers;

use App\Enums\WarrantyCause;
use App\Enums\WarrantyRecovery;
use App\Models\InvoiceItem;
use App\Models\JobCard;
use App\Models\Vehicle;
use App\Support\Money;
use App\Support\ReportPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Work that came back under guarantee: why, what it cost, and whether a
 * supplier is paying for a faulty part. Also answers "is this still
 * under warranty?" for a vehicle at the counter.
 */
class WarrantyController extends Controller
{
    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request->merge(['period' => $request->input('period', 'year')]));

        $returns = JobCard::query()
            ->whereNotNull('warranty_invoice_id')
            ->whereBetween('created_at', [$period->from, $period->to])
            ->with(['vehicle', 'items', 'timeEntries', 'warrantySupplier', 'warrantyInvoice.jobCard.technician'])
            ->latest()
            ->get();

        $term = $request->string('q')->trim()->value();

        return view('warranty.index', [
            'period' => $period,
            'returns' => $returns,
            'byCause' => collect(WarrantyCause::cases())
                ->map(fn (WarrantyCause $cause) => ['label' => $cause->label(), 'jobs' => $returns->where('warranty_cause', $cause)->count()])
                ->push(['label' => 'Cause not recorded', 'jobs' => $returns->whereNull('warranty_cause')->count()])
                ->filter(fn (array $row) => $row['jobs'] > 0)
                ->values(),
            'cost' => (int) $returns->sum(fn (JobCard $job) => $job->partsCost()),
            'recovered' => (int) $returns->sum('warranty_recovered'),
            'toChase' => JobCard::query()
                ->whereIn('warranty_recovery', [WarrantyRecovery::ToClaim, WarrantyRecovery::Claimed])
                ->with(['vehicle', 'warrantySupplier', 'items'])
                ->oldest()
                ->get(),
            'term' => $term,
            'covered' => filled($term) ? $this->covered($term) : null,
        ]);
    }

    /**
     * Record why the work failed and who is paying for it.
     */
    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_unless($jobCard->isWarrantyReturn(), 404);

        $validated = $request->validateWithBag('warranty', [
            'warranty_cause' => ['nullable', Rule::enum(WarrantyCause::class)],
            'warranty_notes' => ['nullable', 'string', 'max:2000'],
            'warranty_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id'), 'required_with:warranty_recovery'],
            'warranty_recovery' => ['nullable', Rule::enum(WarrantyRecovery::class)],
            'warranty_recovered' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [
            'warranty_supplier_id.required_with' => 'Choose the supplier the part is being claimed from.',
        ], [
            'warranty_cause' => 'cause',
            'warranty_supplier_id' => 'supplier',
            'warranty_recovery' => 'claim on the supplier',
            'warranty_recovered' => 'amount recovered',
        ]);

        // Only a faulty part can be claimed back from a supplier.
        $claimable = ($validated['warranty_cause'] ?? null) === WarrantyCause::Part->value;

        $jobCard->update([
            'warranty_cause' => $validated['warranty_cause'] ?? null,
            'warranty_notes' => $validated['warranty_notes'] ?? null,
            'warranty_supplier_id' => $claimable ? ($validated['warranty_supplier_id'] ?? null) : null,
            'warranty_recovery' => $claimable ? ($validated['warranty_recovery'] ?? null) : null,
            'warranty_recovered' => $claimable && ($validated['warranty_recovery'] ?? null) === WarrantyRecovery::Recovered->value
                ? Money::fromInput($validated['warranty_recovered'] ?? 0)
                : 0,
        ]);

        return redirect()->to(route('job-cards.show', $jobCard).'#warranty')->with('status', 'Warranty details saved.');
    }

    /**
     * Invoiced lines still under guarantee for vehicles matching a
     * registration, newest first.
     *
     * @return Collection<int, InvoiceItem>
     */
    private function covered(string $term): Collection
    {
        $plate = Vehicle::normalizeRegistration($term);

        if ($plate === '') {
            return collect();
        }

        return InvoiceItem::query()
            ->whereDate('warranty_until', '>=', today())
            ->whereHas('invoice.jobCard.vehicle', fn ($query) => $query->whereLike('registration', "%{$plate}%"))
            ->with('invoice.jobCard.vehicle')
            ->orderByDesc('invoice_id')
            ->limit(60)
            ->get();
    }
}
