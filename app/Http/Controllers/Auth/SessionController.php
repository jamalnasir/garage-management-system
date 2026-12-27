<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SessionController extends Controller
{
    private const MAX_ATTEMPTS = 8;

    private const LOCKOUT_SECONDS = 900;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Counted per account as well as per address, so one account cannot
        // be guessed at from many addresses.
        $attempts = 'sign-in:'.Str::lower($credentials['email']);

        if (RateLimiter::tooManyAttempts($attempts, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.ceil(RateLimiter::availableIn($attempts) / 60).' minutes.',
            ]);
        }

        $user = User::query()->active()->firstWhere('email', $credentials['email']);

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($attempts, self::LOCKOUT_SECONDS);

            throw ValidationException::withMessages([
                'email' => 'The email or password is not correct, or the account is deactivated.',
            ]);
        }

        RateLimiter::clear($attempts);

        // With two-step sign-in on, the password only gets as far as the code page.
        if ($user->hasTwoStep()) {
            $request->session()->put(SignInCodeController::USER, $user->id);
            $request->session()->put(SignInCodeController::REMEMBER, $request->boolean('remember'));
            $request->session()->put(SignInCodeController::STARTED, now()->getTimestamp());

            return redirect()->route('login.code');
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
