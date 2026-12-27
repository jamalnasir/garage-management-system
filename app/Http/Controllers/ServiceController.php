<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceRequest;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Service;
use App\Support\ServiceList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function index(): View
    {
        $services = Service::query()->with('parts')->orderBy('name')->get();

        return view('services.index', [
            'groups' => Service::grouped($services),
            'starterListMissing' => ServiceList::missing(),
        ]);
    }

    public function loadStarterList(): RedirectResponse
    {
        $added = ServiceList::load();

        return redirect()->route('services.index')->with('status', $added > 0
            ? "{$added} services added. Set a price on the ones you offer and they will appear on estimates."
            : 'Every service on the starter list is already here.');
    }

    public function create(): View
    {
        return view('services.create', [
            'service' => new Service,
            'categories' => Service::categories(),
            'parts' => Part::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = Service::create($request->service());
        $service->parts()->sync($request->parts());

        return redirect()->route('services.index')->with('status', "{$service->name} added to the price list.");
    }

    public function edit(Service $service): View
    {
        $service->load('parts');

        return view('services.edit', [
            'service' => $service,
            'categories' => Service::categories(),
            'parts' => Part::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $service->parts->modelKeys()))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $service->update($request->service());
        $service->parts()->sync($request->parts());

        return redirect()->route('services.index')->with('status', "{$service->name} updated.");
    }

    /**
     * Put a service from the price list on a job's estimate.
     */
    public function addToJobCard(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_if($jobCard->isInvoiced(), 409, 'This job has been invoiced, so its estimate can no longer change.');

        $validated = $request->validate([
            'service_id' => ['required', Rule::exists('services', 'id')->where('is_active', true)],
        ], attributes: ['service_id' => 'service']);

        $service = Service::with('parts')->findOrFail($validated['service_id']);
        $service->addTo($jobCard);

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', "{$service->name} added to the estimate.");
    }
}
