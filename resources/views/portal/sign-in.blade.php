<x-layout.guest title="Your account">
    <x-brand />

    @if (session('sent'))
        <h1 class="mt-6 text-3xl leading-tight">Check your email</h1>
        <p class="mt-3">
            If <span class="font-medium break-all">{{ session('sent') }}</span> is the address we hold for you, a sign-in link is on its way. It works once and for {{ App\Models\PortalToken::MINUTES_VALID }} minutes.
        </p>
        <p class="mt-3 text-sm text-ink-soft">
            Nothing after a few minutes? Check the spam folder, or we may have a different address for you{{ config('garage.phone') ? ': call us on '.config('garage.phone') : '' }}.
        </p>
        <p class="mt-5"><a href="{{ route('portal.sign-in') }}" class="link">Try another address</a></p>
    @else
        <h1 class="mt-6 text-3xl leading-tight">Your account</h1>
        <p class="mt-2 text-ink-soft">See your vehicles, estimates, invoices and appointments. Enter your email and we will send you a link to sign in. There is no password.</p>

        @if (session('status'))
            <p class="mt-4 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]" role="status">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('portal.sign-in.store') }}" class="mt-6 space-y-4">
            @csrf

            <x-field name="email" label="Email">
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" autocomplete="email" required autofocus>
            </x-field>

            <button class="btn btn-primary w-full">Send me a sign-in link</button>
        </form>

        @if (config('garage.booking_enabled'))
            <p class="mt-6 text-sm text-ink-soft">New here? <a href="{{ route('booking.create') }}" class="link">Book your car in</a> without an account.</p>
        @endif
    @endif
</x-layout.guest>
