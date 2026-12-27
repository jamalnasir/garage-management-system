<?php

namespace App\Http\Controllers;

use App\Ai\Assistant;
use App\Enums\ItemKind;
use App\Enums\JobStatus;
use App\Http\Requests\StoreJobCardRequest;
use App\Http\Requests\UpdateJobCardRequest;
use App\Messaging\CustomerUpdates;
use App\Models\Bay;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\Package;
use App\Models\Part;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Statement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class JobCardController extends Controller
{
    public function index(Request $request): View
    {
        $status = JobStatus::tryFrom($request->string('status')->value());

        $jobCards = JobCard::query()
            ->with(['vehicle', 'customer', 'technician'])
            ->search($request->string('q')->trim()->value())
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('job-cards.index', [
            'jobCards' => $jobCards,
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $vehicle = $request->filled('vehicle')
            ? Vehicle::with('customer')->find($request->integer('vehicle'))
            : null;

        if ($vehicle) {
            $appointment = $vehicle->appointments()->upcoming()->find($request->integer('appointment'));

            return view('job-cards.create', [
                'insurers' => Customer::query()->insurers()->orderBy('name')->get(),
                'warrantyInvoices' => $this->invoicesUnderWarranty($vehicle),
                'appointment' => $appointment,
                'vehicle' => $vehicle,
                'jobCard' => new JobCard,
                'technicians' => $this->technicians(),
                'bays' => $this->bays(),
                'openJobCard' => $vehicle->jobCards()->open()->first(),
                'owed' => $vehicle->customer->credit_limit !== null ? Statement::for($vehicle->customer)->total() : 0,
            ]);
        }

        $term = $request->string('q')->trim()->value();

        return view('job-cards.find-vehicle', [
            'term' => $term,
            'vehicles' => filled($term) ? Vehicle::findForFrontDesk($term) : null,
            'purpose' => 'check-in',
        ]);
    }

    public function store(StoreJobCardRequest $request, CustomerUpdates $updates): RedirectResponse
    {
        $vehicle = Vehicle::findOrFail($request->integer('vehicle_id'));

        $jobCard = DB::transaction(function () use ($request, $vehicle) {
            $jobCard = new JobCard($request->jobCard());
            $jobCard->vehicle()->associate($vehicle);
            $jobCard->customer()->associate($vehicle->customer_id);
            $jobCard->openedBy()->associate($request->user());
            $jobCard->save();

            $jobCard->events()->create([
                'user_id' => $request->user()->id,
                'type' => JobCardEvent::OPENED,
                'to_status' => $jobCard->status,
            ]);

            $vehicle->appointments()->upcoming()->find($request->integer('appointment_id'))?->arrive($jobCard);

            return $jobCard;
        });

        $updates->checkedIn($jobCard->load(['vehicle', 'customer']));

        return redirect()
            ->route('job-cards.show', $jobCard)
            ->with('status', "Job card {$jobCard->number} opened.");
    }

    public function show(Request $request, JobCard $jobCard): View
    {
        $jobCard->load(['vehicle', 'customer', 'technician', 'bay', 'openedBy', 'events.user', 'items.part', 'invoice', 'photos', 'inspection.items.photos', 'qualityCheck.checkedBy', 'timeEntries.user', 'deposits', 'invoices.payments', 'invoices.creditNotes', 'insurer', 'warrantyInvoice', 'warrantySupplier', 'estimateRevisions.sentBy']);

        return view('job-cards.show', [
            'jobCard' => $jobCard,
            'statuses' => JobStatus::cases(),
            'kinds' => ItemKind::cases(),
            'parts' => $request->user()->can('manage-records')
                ? Part::query()->active()->orderBy('name')->get()
                : collect(),
            'services' => $request->user()->can('manage-records')
                ? Service::query()->active()->with('parts')->orderBy('name')->get()
                : collect(),
            'packages' => $request->user()->can('manage-records')
                ? Package::query()->active()->with('services.parts')->orderBy('name')->get()
                : collect(),
            'contracts' => $jobCard->vehicle->contracts()->active()->with('services')->get(),
            'assistantOn' => app(Assistant::class)->isOn(),
            'suppliers' => $jobCard->isWarrantyReturn() && $request->user()->can('manage-records')
                ? Supplier::query()->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function edit(JobCard $jobCard): View
    {
        $jobCard->load(['vehicle', 'customer']);

        return view('job-cards.edit', [
            'insurers' => Customer::query()->insurers()->orderBy('name')->get(),
            'warrantyInvoices' => $this->invoicesUnderWarranty($jobCard->vehicle, $jobCard->warranty_invoice_id),
            'appointment' => null,
            'jobCard' => $jobCard,
            'technicians' => $this->technicians($jobCard->technician_id),
            'bays' => $this->bays($jobCard->bay_id),
        ]);
    }

    public function update(UpdateJobCardRequest $request, JobCard $jobCard): RedirectResponse
    {
        $jobCard->update($request->jobCard());

        return redirect()->route('job-cards.show', $jobCard)->with('status', 'Job card updated.');
    }

    /**
     * Earlier invoices for this vehicle whose work is still guaranteed,
     * which a new job might be a return for.
     *
     * @return Collection<int, Invoice>
     */
    private function invoicesUnderWarranty(Vehicle $vehicle, ?int $keep = null): Collection
    {
        return Invoice::query()
            ->sales()
            ->whereRelation('jobCard', 'vehicle_id', $vehicle->id)
            ->where(fn ($query) => $query->whereDate('warranty_until', '>=', today())->orWhere('id', $keep))
            ->with('items')
            ->latest('issued_at')
            ->get();
    }

    /**
     * Bays in use, plus the one the job is already in.
     *
     * @return Collection<int, Bay>
     */
    private function bays(?int $keep = null): Collection
    {
        return Bay::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $keep))
            ->orderBy('name')
            ->get();
    }

    /**
     * Active technicians, plus the one already on the job even if
     * their account has since been deactivated.
     *
     * @return Collection<int, User>
     */
    private function technicians(?int $keep = null): Collection
    {
        return User::query()
            ->technicians()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $keep))
            ->orderBy('name')
            ->get();
    }
}
