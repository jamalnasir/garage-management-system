<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Support\BookingHours;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless(config('garage.booking_enabled'), 404);

        return view('portal.appointment', [
            'vehicles' => $request->attributes->get('customer')->vehicles()->orderBy('registration')->get(),
            'times' => BookingHours::times(),
            'firstDate' => BookingHours::firstDate(),
            'lastDate' => BookingHours::lastDate(),
            'closedDays' => array_intersect_key(BookingHours::DAYS, array_flip(BookingHours::closedDays())),
        ]);
    }

    /**
     * Ask for a time. Like the public booking page, this is a request the
     * front desk accepts or declines, not a confirmed appointment.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('garage.booking_enabled'), 404);

        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');

        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')->where('customer_id', $customer->id)],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', Rule::in(BookingHours::times())],
            'reason' => ['required', 'string', 'max:255'],
        ], attributes: [
            'vehicle_id' => 'vehicle',
            'reason' => 'what the car needs',
        ]);

        $preferredAt = CarbonImmutable::parse("{$validated['date']} {$validated['time']}");

        if (! BookingHours::accepts($preferredAt)) {
            return back()->withInput()->withErrors([
                'date' => 'Choose a day we are open, from tomorrow up to '.BookingHours::lastDate()->format('j F').'.',
            ]);
        }

        $vehicle = $customer->vehicles()->findOrFail($validated['vehicle_id']);

        $bookingRequest = new BookingRequest([
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'registration' => $vehicle->registration,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'preferred_at' => $preferredAt,
            'reason' => $validated['reason'],
        ]);
        $bookingRequest->customer()->associate($customer);
        $bookingRequest->save();

        return redirect()->route('portal.home')->with('status', 'We have your request for '.$preferredAt->format('l j F \a\t H:i').'. We will confirm the time or offer another.');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($appointment->customer_id === $request->attributes->get('customer')->id, 404);

        if (! $appointment->isBooked() || $appointment->scheduled_at->isPast()) {
            return redirect()->route('portal.home')->withErrors(['appointment' => 'That appointment can no longer be cancelled here. Please call us.']);
        }

        $appointment->status = AppointmentStatus::Cancelled;
        $appointment->notes = trim($appointment->notes."\nCancelled by the customer online on ".now()->format('j M Y, H:i').'.');
        $appointment->save();

        return redirect()->route('portal.home')->with('status', 'Your appointment on '.$appointment->scheduled_at->format('l j F').' is cancelled.');
    }
}
