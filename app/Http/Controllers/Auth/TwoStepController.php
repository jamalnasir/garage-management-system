<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Turning two-step sign-in on and off for your own account. Once on, a
 * password alone is not enough: signing in also needs a code from an
 * authenticator app.
 */
class TwoStepController extends Controller
{
    private const PENDING = 'two_step.pending_secret';

    public function edit(Request $request): View
    {
        $user = $request->user();

        if ($user->hasTwoStep()) {
            return view('account.two-step', ['user' => $user, 'secret' => null, 'qr' => null]);
        }

        // The secret stays in the session until a code proves the app has it.
        $secret = $request->session()->get(self::PENDING) ?? Totp::secret();
        $request->session()->put(self::PENDING, $secret);

        return view('account.two-step', [
            'user' => $user,
            'secret' => $secret,
            'qr' => $this->qr(Totp::uri($secret, $user->email, config('garage.name'))),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $secret = $request->session()->get(self::PENDING);

        abort_if($secret === null || $request->user()->hasTwoStep(), 409);

        $request->validate(['code' => ['required', 'string']]);

        if (! Totp::verify($secret, $request->input('code'))) {
            return back()->withErrors(['code' => 'That code is not right. Check the app shows this account and try the newest code.']);
        }

        $codes = self::recoveryCodes();

        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(self::PENDING);

        return redirect()->route('two-step.edit')
            ->with('status', 'Two-step sign-in is on.')
            ->with('recovery_codes', $codes);
    }

    /**
     * Replace the recovery codes, for when some are used or the list is lost.
     */
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasTwoStep(), 409);

        $request->validate(['current_password' => ['required', 'current_password']]);

        $codes = self::recoveryCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('two-step.edit')
            ->with('status', 'New recovery codes made. The old ones no longer work.')
            ->with('recovery_codes', $codes);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);

        $request->user()->clearTwoStep();

        return redirect()->route('two-step.edit')->with('status', 'Two-step sign-in is off.');
    }

    /**
     * The owner clears it for someone who has lost their phone and codes.
     */
    public function reset(User $user): RedirectResponse
    {
        $user->clearTwoStep();

        return back()->with('status', "Two-step sign-in is off for {$user->name}. They can sign in with their password and set it up again.");
    }

    /**
     * @return list<string>
     */
    private static function recoveryCodes(): array
    {
        return array_map(fn () => strtolower(Str::random(5).'-'.Str::random(5)), range(1, 8));
    }

    private function qr(string $uri): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(192, 0), new SvgImageBackEnd)))->writeString($uri);
    }
}
