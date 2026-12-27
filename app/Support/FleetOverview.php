<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Vehicle;
use Illuminate\Support\Collection;

/**
 * A fleet account vehicle by vehicle: where each one is now, when it was
 * last in and is next due, and what was invoiced for it in a period.
 */
class FleetOverview
{
    /**
     * @param  Collection<int, array{vehicle: Vehicle, open: ?JobCard, lastVisit: ?JobCard, visits: int, spend: int}>  $rows
     */
    private function __construct(
        public readonly Customer $fleet,
        public readonly ReportPeriod $period,
        public readonly Collection $rows,
    ) {}

    public static function for(Customer $fleet, ReportPeriod $period): self
    {
        $vehicles = $fleet->vehicles()
            ->with([
                'jobCards' => fn ($query) => $query->latest(),
                'contracts' => fn ($query) => $query->active(),
            ])
            ->orderByRaw('fleet_number is null')
            ->orderBy('fleet_number')
            ->orderBy('registration')
            ->get();

        // What the fleet itself was billed. Work an insurer paid for is on the insurer's account.
        $invoices = Invoice::query()
            ->sales()
            ->where('customer_id', $fleet->id)
            ->whereBetween('issued_at', [$period->from, $period->to])
            ->with('jobCard:id,vehicle_id')
            ->get()
            ->groupBy(fn (Invoice $invoice) => $invoice->jobCard->vehicle_id);

        return new self($fleet, $period, $vehicles->map(fn (Vehicle $vehicle) => [
            'vehicle' => $vehicle,
            'open' => $vehicle->jobCards->first(fn (JobCard $job) => $job->status->isOpen()),
            'lastVisit' => $vehicle->jobCards->first(fn (JobCard $job) => ! $job->status->isOpen()),
            'visits' => $invoices->get($vehicle->id, collect())->count(),
            'spend' => (int) $invoices->get($vehicle->id, collect())->sum(fn (Invoice $invoice) => $invoice->net()),
        ]));
    }

    public function spend(): int
    {
        return (int) $this->rows->sum('spend');
    }

    public function inWorkshop(): int
    {
        return $this->rows->whereNotNull('open')->count();
    }

    public function serviceDue(): int
    {
        return $this->rows->filter(fn (array $row) => $row['vehicle']->next_service_on?->lte(today()))->count();
    }
}
