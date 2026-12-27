<?php

namespace App\Http\Controllers;

use App\Models\ContractPlan;
use App\Models\Service;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContractPlanController extends Controller
{
    public function index(): View
    {
        return view('contract-plans.index', [
            'plans' => ContractPlan::query()
                ->with('services.parts')
                ->withCount(['contracts as active_count' => fn ($query) => $query->active()])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('contract-plans.create', [
            'plan' => new ContractPlan(['months' => 12]),
            'services' => Service::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $plan = ContractPlan::create($data['plan']);
        $plan->services()->sync($data['services']);

        return redirect()->route('contract-plans.index')->with('status', "{$plan->name} added.");
    }

    public function edit(ContractPlan $contractPlan): View
    {
        $contractPlan->load('services');

        return view('contract-plans.edit', [
            'plan' => $contractPlan,
            'services' => Service::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $contractPlan->services->modelKeys()))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(Request $request, ContractPlan $contractPlan): RedirectResponse
    {
        $data = $this->validated($request);

        $contractPlan->update($data['plan']);
        $contractPlan->services()->sync($data['services']);

        return redirect()->route('contract-plans.index')->with('status', "{$contractPlan->name} updated. Contracts already sold keep their terms.");
    }

    /**
     * @return array{plan: array<string, mixed>, services: array<int, array{quantity: int}>}
     */
    private function validated(Request $request): array
    {
        $request->merge([
            'is_active' => $request->boolean('is_active'),
            'covers_parts' => $request->boolean('covers_parts'),
            'taxable' => config('garage.tax_rate') > 0 ? $request->boolean('taxable') : true,
            'services' => collect($request->input('services', []))
                ->filter(fn ($row) => is_array($row) && filled($row['service_id'] ?? null))
                ->values()
                ->all(),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'covers_parts' => ['boolean'],
            'taxable' => ['boolean'],
            'is_active' => ['boolean'],
            'services' => ['required', 'array', 'min:1', 'max:20'],
            'services.*.service_id' => ['required', 'integer', 'distinct', Rule::exists('services', 'id')],
            'services.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ], [
            'services.required' => 'Choose at least one service the contract covers.',
            'services.*.service_id.distinct' => 'Each service can only be listed once.',
            'services.*.quantity.required' => 'Enter how many times each service can be used.',
        ], [
            'months' => 'length',
            'services.*.quantity' => 'number of uses',
        ]);

        return [
            'plan' => [
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price' => Money::fromInput($validated['price']),
                'months' => (int) $validated['months'],
                'covers_parts' => $validated['covers_parts'],
                'taxable' => $validated['taxable'],
                'is_active' => $validated['is_active'],
            ],
            'services' => collect($validated['services'])
                ->mapWithKeys(fn (array $row) => [(int) $row['service_id'] => ['quantity' => (int) $row['quantity']]])
                ->all(),
        ];
    }
}
