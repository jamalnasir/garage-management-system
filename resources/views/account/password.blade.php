<x-layout.app title="Change password">
    <form method="POST" action="{{ route('password.update') }}" class="sheet max-w-md space-y-4 p-5">
        @csrf
        @method('PUT')

        <x-field name="current_password" label="Current password">
            <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password" required>
        </x-field>

        <x-field name="password" label="New password" hint="At least 8 characters.">
            <input id="password" name="password" type="password" class="input" autocomplete="new-password" required>
        </x-field>

        <x-field name="password_confirmation" label="Repeat new password">
            <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" required>
        </x-field>

        <button class="btn btn-primary">Change password</button>
    </form>

    <section class="sheet mt-5 max-w-md p-5">
        <h2 class="text-xl">Two-step sign-in</h2>
        <p class="mt-1 text-[0.9375rem] text-ink-soft">
            {{ auth()->user()->hasTwoStep() ? 'On. Signing in needs a code from your authenticator app.' : 'Off. Turn it on so a stolen password is not enough to sign in.' }}
        </p>
        <a href="{{ route('two-step.edit') }}" class="btn btn-plain mt-3">{{ auth()->user()->hasTwoStep() ? 'Manage' : 'Turn on' }}</a>
    </section>
</x-layout.app>
