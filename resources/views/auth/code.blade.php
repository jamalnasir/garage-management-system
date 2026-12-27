<x-layout.guest title="Enter your code">
    <h1 class="text-4xl leading-none">{{ config('garage.name') }}</h1>
    <p class="mt-2 text-ink-soft">Enter the six-digit code from your authenticator app.</p>

    <form method="POST" action="{{ route('login.code.store') }}" class="mt-8 space-y-4">
        @csrf

        <x-field name="code" label="Code" hint="Lost your phone? Enter one of your recovery codes instead.">
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" class="input text-lg tracking-widest" required autofocus>
        </x-field>

        <button class="btn btn-primary w-full py-2.5 text-base">Sign in</button>
    </form>

    <p class="mt-6 text-sm text-ink-soft"><a href="{{ route('login') }}" class="link">Start again</a>. No codes left? Ask the garage owner to reset two-step sign-in for you.</p>
</x-layout.guest>
