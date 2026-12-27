<?php

namespace App\Http\Controllers;

use App\Mail\AppointmentBooked;
use App\Models\BookingRequest;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class BookingRequestController extends Controller
{
    public function index(): View
    {
        $requests = BookingRequest::query()->pending()->orderBy('preferred_at')->get();

        $known = Vehicle::query()
            ->with('customer')
            ->whereIn('registration', $requests->map(fn (BookingRequest $request) => Vehicle::normalizeRegistration($request->registration)))
            ->get()
            ->keyBy('registration');

        return view('appointments.requests', [
            'requests' => $requests,
            'known' => $known,
        ]);
    }

    public function accept(Request $request, BookingRequest $bookingRequest): RedirectResponse
    {
        abort_unless($bookingRequest->status === BookingRequest::PENDING, 409);

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
        ], attributes: ['scheduled_at' => 'date and time']);

        $appointment = $bookingRequest->accept(now()->parse($validated['scheduled_at']), $request->user());
        $appointment->load(['customer', 'vehicle']);

        $email = $appointment->customer->email ?? $bookingRequest->email;

        if (filled($email)) {
            Mail::to($email)->send(new AppointmentBooked($appointment));
        }

        return redirect()
            ->route('booking-requests.index')
            ->with('status', "Booked {$appointment->vehicle->registration} for {$appointment->scheduled_at->format('D j M, H:i')}."
                .(filled($email) ? " A confirmation was sent to {$email}." : ' No email address was given, so call the customer to confirm.'));
    }

    public function decline(BookingRequest $bookingRequest): RedirectResponse
    {
        abort_unless($bookingRequest->status === BookingRequest::PENDING, 409);

        $bookingRequest->decline();

        return redirect()
            ->route('booking-requests.index')
            ->with('status', "Request from {$bookingRequest->name} declined. Call them on {$bookingRequest->phone} to offer another time.");
    }
}
