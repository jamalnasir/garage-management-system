<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Http\Requests\AppointmentRequest;
use App\Mail\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Bay;
use App\Models\Vehicle;
use App\Support\Capacity;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function index(Request $request): View
    {
        if ($request->boolean('past')) {
            return view('appointments.past', [
                'appointments' => Appointment::query()
                    ->with(['customer', 'vehicle', 'jobCard'])
                    ->where(fn ($query) => $query
                        ->where('status', '!=', AppointmentStatus::Booked)
                        ->orWhere('scheduled_at', '<', today()))
                    ->latest('scheduled_at')
                    ->paginate(25)
                    ->withQueryString(),
            ]);
        }

        $appointments = Appointment::query()
            ->upcoming()
            ->with(['customer', 'vehicle', 'bay'])
            ->orderBy('scheduled_at')
            ->get();

        $last = $appointments->last()?->scheduled_at->toImmutable() ?? CarbonImmutable::today();

        return view('appointments.index', [
            'days' => $appointments->groupBy(fn (Appointment $appointment) => $appointment->scheduled_at->toDateString()),
            'serviceDue' => Vehicle::serviceDue()->count(),
            'capacity' => Capacity::days(CarbonImmutable::today(), (int) CarbonImmutable::today()->diffInDays($last->startOfDay()) + 1),
        ]);
    }

    public function create(Request $request): View
    {
        $vehicle = $request->filled('vehicle')
            ? Vehicle::with('customer')->find($request->integer('vehicle'))
            : null;

        if (! $vehicle) {
            $term = $request->string('q')->trim()->value();

            return view('job-cards.find-vehicle', [
                'term' => $term,
                'vehicles' => filled($term) ? Vehicle::findForFrontDesk($term) : null,
                'purpose' => 'appointment',
            ]);
        }

        return view('appointments.create', [
            'vehicle' => $vehicle,
            'appointment' => new Appointment,
            'bays' => Bay::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(AppointmentRequest $request): RedirectResponse
    {
        $vehicle = Vehicle::with('customer')->findOrFail($request->integer('vehicle_id'));

        $appointment = new Appointment($request->validated());
        $appointment->vehicle()->associate($vehicle);
        $appointment->customer()->associate($vehicle->customer);
        $appointment->bookedBy()->associate($request->user());
        $appointment->save();

        return redirect()
            ->route('appointments.index')
            ->with('status', $this->confirm($appointment, 'Appointment booked.'));
    }

    public function edit(Appointment $appointment): View
    {
        $appointment->load('vehicle.customer');

        return view('appointments.edit', [
            'appointment' => $appointment,
            'vehicle' => $appointment->vehicle,
            'bays' => Bay::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $appointment->bay_id))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(AppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $appointment->fill($request->validated());

        $moved = $appointment->isDirty('scheduled_at');

        if ($moved) {
            $appointment->reminded_at = null;
        }

        $appointment->save();

        return redirect()
            ->route('appointments.index')
            ->with('status', $moved ? $this->confirm($appointment, 'Appointment moved.') : 'Appointment updated.');
    }

    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                AppointmentStatus::Booked->value,
                AppointmentStatus::Cancelled->value,
                AppointmentStatus::NoShow->value,
            ])],
        ]);

        $appointment->status = AppointmentStatus::from($validated['status']);
        $appointment->save();

        return back()->with('status', "Appointment marked as {$appointment->status->label()}.");
    }

    /**
     * Email the customer the time, when there is an address to send it to.
     */
    private function confirm(Appointment $appointment, string $message): string
    {
        $appointment->loadMissing(['customer', 'vehicle']);

        if (blank($appointment->customer->email)) {
            return $message.' The customer has no email address, so no confirmation was sent.';
        }

        Mail::to($appointment->customer->email)->send(new AppointmentBooked($appointment));

        return $message." A confirmation was sent to {$appointment->customer->email}.";
    }
}
