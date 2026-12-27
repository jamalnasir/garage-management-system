<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Mail\PortalSignIn;
use App\Models\Customer;
use App\Models\PortalToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * Customers sign in with a link sent to the email address the garage
 * holds for them. There are no passwords.
 */
class SessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        abort_unless(config('garage.portal_enabled'), 404);

        if ($request->session()->has(EnsurePortalCustomer::SESSION_KEY)) {
            return redirect()->route('portal.home');
        }

        return view('portal.sign-in');
    }

    /**
     * Send the link if the address is on record. The answer is the same
     * either way, so the page cannot be used to find out who is a customer.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('garage.portal_enabled'), 404);

        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $customer = Customer::query()
            ->where('is_insurer', false)
            ->whereRaw('lower(email) = ?', [mb_strtolower($validated['email'])])
            ->orderBy('id')
            ->first();

        if ($customer) {
            Mail::to($customer->email)->send(new PortalSignIn($customer, PortalToken::issue($customer)));
        }

        return redirect()->route('portal.sign-in')->with('sent', $validated['email']);
    }

    public function enter(Request $request, string $token): RedirectResponse
    {
        abort_unless(config('garage.portal_enabled'), 404);

        $customer = PortalToken::redeem($token);

        if (! $customer) {
            return redirect()->route('portal.sign-in')->withErrors([
                'email' => 'That link has been used or has run out. Enter your email for a new one.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put(EnsurePortalCustomer::SESSION_KEY, $customer->id);

        return redirect()->route('portal.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(EnsurePortalCustomer::SESSION_KEY);
        $request->session()->regenerateToken();

        return redirect()->route('portal.sign-in')->with('status', 'You are signed out.');
    }
}
