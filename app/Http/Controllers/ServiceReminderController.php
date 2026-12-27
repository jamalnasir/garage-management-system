<?php

namespace App\Http\Controllers;

use App\Mail\ServiceDue;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class ServiceReminderController extends Controller
{
    public function index(): View
    {
        return view('reminders.index', [
            'vehicles' => Vehicle::query()->serviceDue()->with('customer')->paginate(30),
        ]);
    }

    public function store(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->load('customer');

        if ($vehicle->next_service_on === null) {
            return back()->withErrors(['reminder' => 'This vehicle has no service date set.']);
        }

        if (blank($vehicle->customer->email)) {
            return back()->withErrors(['reminder' => "{$vehicle->customer->name} has no email address on record."]);
        }

        Mail::to($vehicle->customer->email)->send(new ServiceDue($vehicle));

        $vehicle->markReminded();

        return back()->with('status', "Reminder sent to {$vehicle->customer->email}.");
    }

    /**
     * Record a reminder given another way, such as a call or a WhatsApp
     * message, so the vehicle is not chased twice.
     */
    public function update(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->markReminded();

        return back()->with('status', "{$vehicle->registration} marked as reminded.");
    }

    public function reschedule(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validate([
            'next_service_on' => ['nullable', 'date'],
        ]);

        $vehicle->update($validated);

        return back()->with('status', $vehicle->next_service_on
            ? 'Next service set for '.$vehicle->next_service_on->format('j M Y').'.'
            : 'Service reminder turned off for this vehicle.');
    }
}
