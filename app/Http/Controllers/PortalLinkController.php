<?php

namespace App\Http\Controllers;

use App\Mail\PortalSignIn;
use App\Models\Customer;
use App\Models\PortalToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

/**
 * The front desk sends a customer their sign-in link, for someone on the
 * phone who has not used the portal before.
 */
class PortalLinkController extends Controller
{
    public function __invoke(Customer $customer): RedirectResponse
    {
        abort_unless(config('garage.portal_enabled') && ! $customer->is_insurer, 404);

        if (blank($customer->email)) {
            return back()->withErrors(['customer' => 'Add an email address for this customer first; the sign-in link is sent by email.']);
        }

        Mail::to($customer->email)->send(new PortalSignIn($customer, PortalToken::issue($customer)));

        return back()->with('status', "A sign-in link was sent to {$customer->email}. It works for ".PortalToken::MINUTES_VALID.' minutes.');
    }
}
