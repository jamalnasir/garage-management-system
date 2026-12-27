<?php

namespace App\Http\Controllers;

use App\Models\JobCard;
use App\Models\Package;
use App\Models\Service;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PackageController extends Controller
{
    public function index(): View
    {
        return view('packages.index', [
            'packages' => Package::query()->with('services.parts')->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('packages.create', [
            'package' => new Package,
            'services' => Service::grouped(Service::query()->active()->orderBy('name')->get()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $package = Package::create($data['package']);
        $package->services()->sync($data['services']);

        return redirect()->route('packages.index')->with('status', "{$package->name} added.");
    }

    public function edit(Package $package): View
    {
        $package->load('services');

        return view('packages.edit', [
            'package' => $package,
            'services' => Service::grouped(Service::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $package->services->modelKeys()))
                ->orderBy('name')
                ->get()),
        ]);
    }

    public function update(Request $request, Package $package): RedirectResponse
    {
        $data = $this->validated($request);

        $package->update($data['package']);
        $package->services()->sync($data['services']);

        return redirect()->route('packages.index')->with('status', "{$package->name} updated.");
    }

    /**
     * Put a package on a job's estimate.
     */
    public function addToJobCard(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_if($jobCard->isInvoiced(), 409, 'This job has been invoiced, so its estimate can no longer change.');

        $validated = $request->validate([
            'package_id' => ['required', Rule::exists('packages', 'id')->where('is_active', true)],
        ], attributes: ['package_id' => 'package']);

        $package = Package::findOrFail($validated['package_id']);
        $package->addTo($jobCard);

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', "{$package->name} added to the estimate.");
    }

    /**
     * @return array{package: array<string, mixed>, services: list<int>}
     */
    private function validated(Request $request): array
    {
        $request->merge(['is_active' => $request->boolean('is_active')]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'is_active' => ['boolean'],
            'services' => ['required', 'array', 'min:2', 'max:30'],
            'services.*' => ['integer', 'distinct', Rule::exists('services', 'id')],
        ], [
            'services.required' => 'Tick the services this package includes.',
            'services.min' => 'A package needs at least two services.',
        ], [
            'price' => 'package price',
        ]);

        return [
            'package' => [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price' => Money::fromInput($validated['price']),
                'is_active' => $validated['is_active'],
            ],
            'services' => array_map('intval', $validated['services']),
        ];
    }
}
