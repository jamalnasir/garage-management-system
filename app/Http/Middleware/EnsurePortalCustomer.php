<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a signed-in customer through to their own pages. The customer is
 * kept in the session, apart from staff sign-ins.
 */
class EnsurePortalCustomer
{
    public const SESSION_KEY = 'portal.customer_id';

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('garage.portal_enabled'), 404);

        $customer = Customer::query()
            ->where('is_insurer', false)
            ->find($request->session()->get(self::SESSION_KEY));

        if (! $customer) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('portal.sign-in');
        }

        $request->attributes->set('customer', $customer);

        return $next($request);
    }
}
