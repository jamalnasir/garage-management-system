<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * The second step of signing in: the password was right, and the account
 * also needs a code from its authenticator app or a recovery code.
 */
class SignInCodeController extends Controller
{
    public const USER = 'sign_in.user_id';

    public const REMEMBER = 'sign_in.remember';

    public const STARTED = 'sign_in.started';

    /**
     * How long after the password the code may still be entered.
     */
    private const MINUTES = 10;

    private const MAX_ATTEMPTS = 6;

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->waiting($request)) {
            return redirect()->route('login');
        }

        return view('auth.code');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->waiting($request);

        if (! $user) {
            return redirect()->route('login');
        }

        $request->validate(['code' => ['required', 'string', 'max:40']]);

        $code = trim($request->input('code'));
        $attempts = 'sign-in-code:'.$user->id;

        if (RateLimiter::tooManyAttempts($attempts, self::MAX_ATTEMPTS)) {
            return back()->withErrors(['code' => 'Too many wrong codes. Try again in '.ceil(RateLimiter::availableIn($attempts) / 60).' minutes.']);
        }

        // A code works once, so one read over a shoulder cannot be used again.
        $fresh = Totp::verify($user->two_factor_secret, $code)
            && Cache::add("sign-in-code-used:{$user->id}:{$code}", true, now()->addMinutes(3));

        if (! $fresh && ! $user->useRecoveryCode($code)) {
            RateLimiter::hit($attempts, 900);

            return back()->withErrors(['code' => 'That code is not right. Codes change every 30 seconds; use the newest one.']);
        }

        RateLimiter::clear($attempts);

        Auth::login($user, (bool) $request->session()->pull(self::REMEMBER));

        $request->session()->forget([self::USER, self::STARTED]);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    private function waiting(Request $request): ?User
    {
        // The password step only stays good for a few minutes.
        if ($request->session()->get(self::STARTED, 0) < now()->subMinutes(self::MINUTES)->getTimestamp()) {
            $request->session()->forget([self::USER, self::REMEMBER, self::STARTED]);

            return null;
        }

        $user = User::query()->active()->find($request->session()->get(self::USER));

        return $user?->hasTwoStep() ? $user : null;
    }
}
