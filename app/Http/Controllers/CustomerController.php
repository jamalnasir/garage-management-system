<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Support\Statement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $customers = Customer::query()
            ->where('is_insurer', false)
            ->search($request->string('q')->trim()->value())
            ->withCount('vehicles')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('customers.index', ['customers' => $customers]);
    }

    public function create(): View
    {
        return view('customers.create', ['customer' => new Customer]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $customer = Customer::create($request->customer());

        return redirect()
            ->route('customers.vehicles.create', $customer)
            ->with('status', 'Customer saved. Now add their vehicle.');
    }

    public function show(Customer $customer): View|RedirectResponse
    {
        if ($customer->is_insurer) {
            return redirect()->route('insurers.show', $customer);
        }

        $customer->load([
            'vehicles' => fn ($query) => $query->orderBy('registration'),
            'jobCards' => fn ($query) => $query->with(['vehicle', 'technician'])->latest()->limit(20),
            'complaints',
        ]);

        return view('customers.show', [
            'customer' => $customer,
            'statement' => Statement::for($customer),
        ]);
    }

    public function edit(Customer $customer): View|RedirectResponse
    {
        if ($customer->is_insurer) {
            return redirect()->route('insurers.edit', $customer);
        }

        return view('customers.edit', ['customer' => $customer]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->customer());

        return redirect()->route('customers.show', $customer)->with('status', 'Customer updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        // An insurer is removed from its own screens, and never while claims name it.
        if ($customer->is_insurer || $customer->vehicles()->exists() || $customer->jobCards()->exists() || $customer->invoices()->exists()) {
            return back()->withErrors([
                'customer' => 'This customer has vehicles or job cards on record and cannot be deleted.',
            ]);
        }

        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Customer deleted.');
    }
}
