<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Contract;
use App\Models\ContractPlan;
use App\Models\ContractService;
use App\Models\JobCard;
use App\Models\Vehicle;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $show = in_array($request->input('show'), ['ending', 'all'], true) ? $request->input('show') : 'active';

        return view('contracts.index', [
            'show' => $show,
            'contracts' => Contract::query()
                ->when($show === 'active', fn ($query) => $query->active())
                ->when($show === 'ending', fn ($query) => $query->endingSoon())
                ->with(['customer', 'vehicle', 'services', 'payments'])
                ->orderBy($show === 'all' ? 'id' : 'ends_on', $show === 'all' ? 'desc' : 'asc')
                ->paginate(25)
                ->withQueryString(),
            'endingCount' => Contract::query()->endingSoon()->count(),
            'planCount' => ContractPlan::query()->active()->count(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $vehicle = Vehicle::with('customer')->find($request->integer('vehicle'));

        if (! $vehicle) {
            return redirect()->route('customers.index')->with('status', 'Open the vehicle the contract is for, then choose "Sell a contract".');
        }

        return view('contracts.create', [
            'vehicle' => $vehicle,
            'plans' => ContractPlan::query()->active()->with('services')->orderBy('name')->get(),
            'current' => $vehicle->contracts()->active()->first(),
            'methods' => array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method !== PaymentMethod::Online),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')],
            'contract_plan_id' => ['required', 'integer', Rule::exists('contract_plans', 'id')->where('is_active', true)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.today()->subMonth()->toDateString()],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Online)],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], attributes: [
            'contract_plan_id' => 'plan',
            'starts_on' => 'start date',
            'method' => 'payment method',
        ]);

        $contract = Contract::sell(
            ContractPlan::findOrFail($validated['contract_plan_id']),
            Vehicle::findOrFail($validated['vehicle_id']),
            Carbon::parse($validated['starts_on']),
            $request->user(),
            $validated['notes'] ?? null,
        );

        if (filled($validated['method'] ?? null)) {
            $contract->payments()->create([
                'amount' => $contract->total,
                'method' => $validated['method'],
                'reference' => $validated['reference'] ?? null,
                'paid_at' => now(),
                'received_by' => $request->user()->id,
            ]);
        }

        return redirect()
            ->route('contracts.show', $contract)
            ->with('status', "Contract {$contract->number} sold.".(filled($validated['method'] ?? null) ? ' Payment recorded.' : ' No payment has been recorded yet.'));
    }

    public function show(Contract $contract): View
    {
        $contract->load(['customer', 'vehicle', 'plan', 'soldBy', 'services', 'payments.receivedBy', 'uses.jobCard']);

        return view('contracts.show', [
            'contract' => $contract,
            'methods' => array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method !== PaymentMethod::Online),
        ]);
    }

    public function pay(Request $request, Contract $contract): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Online)],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        $contract->load('payments');
        $amount = Money::fromInput($validated['amount']);

        if ($amount > $contract->balance()) {
            return back()->withInput()->withErrors([
                'amount' => 'That is more than the '.Money::format($contract->balance()).' still owed on this contract.',
            ]);
        }

        $contract->payments()->create([
            'amount' => $amount,
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'paid_at' => now(),
            'received_by' => $request->user()->id,
        ]);

        return redirect()->route('contracts.show', $contract)->with('status', Money::format($amount).' received.');
    }

    /**
     * Stop a contract early. What was paid stays on record; any refund is
     * settled with the customer outside the system.
     */
    public function cancel(Contract $contract): RedirectResponse
    {
        if (! $contract->isCancelled()) {
            $contract->cancelled_at = now();
            $contract->save();
        }

        return redirect()->route('contracts.show', $contract)->with('status', "Contract {$contract->number} cancelled. Nothing more can be used on it.");
    }

    /**
     * Put a service the contract covers on a job's estimate, free of charge.
     */
    public function cover(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_if($jobCard->isInvoiced(), 409, 'This job has been invoiced, so its estimate can no longer change.');

        $validated = $request->validate([
            'contract_service_id' => ['required', 'integer', Rule::exists('contract_services', 'id')],
        ]);

        $covered = ContractService::with('contract')->findOrFail($validated['contract_service_id']);
        $contract = $covered->contract;

        $problem = match (true) {
            $contract->vehicle_id !== $jobCard->vehicle_id => 'That contract is for a different vehicle.',
            ! $contract->isActive() => "Contract {$contract->number} is not running, so nothing can be used on it.",
            $covered->remaining() === 0 => "{$covered->name} has been used up on contract {$contract->number}.",
            default => null,
        };

        if ($problem) {
            return redirect()->to(route('job-cards.show', $jobCard).'#estimate')->withErrors(['contract_service_id' => $problem]);
        }

        $contract->cover($covered, $jobCard, $request->user());

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', "{$covered->name} added at no charge under contract {$contract->number}.");
    }
}
