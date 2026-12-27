<?php

namespace App\Http\Controllers;

use App\Models\BookingRequest;
use App\Models\VehicleMake;
use App\Support\BookingHours;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The public page where a customer asks for an appointment.
 */
class BookingController extends Controller
{
    public function create(): View
    {
        abort_unless(config('garage.booking_enabled'), 404);

        return view('booking.create', [
            'times' => BookingHours::times(),
            'firstDate' => BookingHours::firstDate(),
            'lastDate' => BookingHours::lastDate(),
            'closedDays' => array_intersect_key(BookingHours::DAYS, array_flip(BookingHours::closedDays())),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('garage.booking_enabled'), 404);

        // A field people never see. Programs that fill in every field give
        // themselves away, and are told it worked.
        if ($request->filled('website')) {
            return redirect()->route('booking.thanks');
        }

        // "Not listed" in a dropdown sends the name typed beside it.
        foreach (['make', 'model'] as $field) {
            if ($request->input($field) === '__other') {
                $request->merge([$field => trim((string) $request->input("{$field}_other")) ?: null]);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:6', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'registration' => ['required', 'string', 'max:20'],
            'make' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', Rule::in(BookingHours::times())],
            'reason' => ['required', 'string', 'max:255'],
        ], attributes: [
            'registration' => 'registration number',
            'reason' => 'what the car needs',
        ]);

        $preferredAt = CarbonImmutable::parse("{$validated['date']} {$validated['time']}");

        if (! BookingHours::accepts($preferredAt)) {
            return back()->withInput()->withErrors([
                'date' => 'Choose a day we are open, from tomorrow up to '.BookingHours::lastDate()->format('j F').'.',
            ]);
        }

        BookingRequest::create([
            ...collect($validated)->except(['date', 'time'])->all(),
            'preferred_at' => $preferredAt,
        ]);

        return redirect()->route('booking.thanks');
    }

    /**
     * The models of one make, for the booking form's dropdown. Public,
     * like the page it serves, and gives out nothing but model names.
     */
    public function models(Request $request): JsonResponse
    {
        abort_unless(config('garage.booking_enabled'), 404);

        $make = VehicleMake::named($request->string('make')->value());

        return response()->json($make ? $make->models()->get(['name'])->map->only('name')->values() : []);
    }

    public function thanks(): View
    {
        return view('booking.thanks');
    }
}
