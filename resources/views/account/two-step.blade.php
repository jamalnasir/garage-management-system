<x-layout.app title="Two-step sign-in">
    <x-slot:back>
        <a href="{{ route('password.edit') }}" class="link">Password</a>
    </x-slot:back>

    <div class="max-w-xl space-y-5">
        @if (session('recovery_codes'))
            <section class="sheet border-l-4 border-l-hivis p-5">
                <h2 class="text-xl">Keep these recovery codes</h2>
                <p class="mt-1 text-[0.9375rem] text-ink-soft">Each one signs you in once if you lose your phone. They are shown only now, so write them down or print this page.</p>
                <ul class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-[0.9375rem]">
                    @foreach (session('recovery_codes') as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn btn-plain no-print mt-4" onclick="window.print()">Print</button>
            </section>
        @endif

        @if ($user->hasTwoStep())
            <section class="sheet p-5">
                <h2 class="text-xl">Two-step sign-in is on</h2>
                <p class="mt-1 text-[0.9375rem] text-ink-soft">
                    Since {{ $user->two_factor_confirmed_at->format('j F Y') }}. Signing in needs your password and a code from your authenticator app.
                    {{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.
                </p>
            </section>

            <form method="POST" action="{{ route('two-step.update') }}" class="sheet no-print space-y-4 p-5">
                @csrf
                @method('PUT')
                <h2 class="font-medium">Make new recovery codes</h2>
                <x-field name="current_password" label="Your password">
                    <input id="current_password" name="current_password" type="password" class="input max-w-xs" autocomplete="current-password" required>
                </x-field>
                <button class="btn btn-plain">Make new codes</button>
            </form>

            <form method="POST" action="{{ route('two-step.destroy') }}" class="sheet no-print space-y-4 p-5">
                @csrf
                @method('DELETE')
                <h2 class="font-medium">Turn it off</h2>
                <div>
                    <label for="off_password" class="field-label">Your password</label>
                    <input id="off_password" name="current_password" type="password" class="input max-w-xs" autocomplete="current-password" required>
                </div>
                <button class="btn btn-plain">Turn off two-step sign-in</button>
            </form>
        @else
            <section class="sheet p-5">
                <h2 class="text-xl">Turn on two-step sign-in</h2>
                <p class="mt-1 text-[0.9375rem] text-ink-soft">With it on, a stolen password is not enough to get into your account.</p>

                <ol class="mt-4 list-decimal space-y-4 pl-5 text-[0.9375rem]">
                    <li>Install an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator or Authy.</li>
                    <li>
                        In the app, add an account and scan this code.
                        <div class="mt-3 inline-block rounded-md border border-line bg-white p-3">{!! $qr !!}</div>
                        <p class="mt-2 text-sm text-ink-soft">Cannot scan it? Type this key into the app instead: <span class="font-mono text-ink">{{ App\Support\Totp::spaced($secret) }}</span></p>
                    </li>
                    <li>
                        Enter the six-digit code the app now shows.
                        <form method="POST" action="{{ route('two-step.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
                            @csrf
                            <x-field name="code" label="Code">
                                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" class="input w-40 text-lg tracking-widest" required>
                            </x-field>
                            <button class="btn btn-primary">Turn it on</button>
                        </form>
                    </li>
                </ol>
            </section>
        @endif
    </div>
</x-layout.app>
