<x-layout.guest title="Sign in">
    @if (App\Support\Logo::exists())
        <img src="{{ App\Support\Logo::url() }}" alt="" class="mb-4 max-h-20 max-w-56">
    @endif
    <h1 class="text-4xl leading-none">{{ config('garage.name') }}</h1>
    <p class="mt-2 text-ink-soft">Sign in to open the workshop board.</p>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-4">
        @csrf

        <x-field name="email" label="Email">
            <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" autocomplete="username" required autofocus>
        </x-field>

        <x-field name="password" label="Password">
            <input id="password" name="password" type="password" class="input" autocomplete="current-password" required>
        </x-field>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="remember" value="1" class="size-4 accent-petrol">
            Keep me signed in on this device
        </label>

        <button class="btn btn-primary w-full py-2.5 text-base">Sign in</button>
    </form>

    <p class="mt-6 text-sm text-ink-soft">Forgot your password? Ask the garage owner to set a new one.</p>

    @if (config('garage.portal_enabled'))
        <p class="mt-4 border-t border-line pt-4 text-sm text-ink-soft">
            This page is for staff. Customers,
            <a href="{{ route('portal.sign-in') }}" class="link">sign in to your account here</a>.
        </p>
    @endif

    {{-- The sample accounts from the seeder. Never listed on a live site. --}}
    @if (! app()->isProduction() && ($demo = App\Models\User::query()->active()->where('email', 'like', '%@garage.test')->orderBy('id')->get())->isNotEmpty())
        <section class="mt-6 rounded-lg border border-line bg-paper p-4" aria-labelledby="demo-accounts">
            <h2 id="demo-accounts" class="font-medium">Demo accounts</h2>
            <p class="mt-1 text-sm text-ink-soft">Pick one to fill in the form. The password for all of them is <code>password</code>.</p>
            <ul class="mt-3 divide-y divide-line text-[0.9375rem]">
                @foreach ($demo as $account)
                    <li class="flex items-baseline justify-between gap-3 py-1.5">
                        <span>{{ $account->role->label() }}</span>
                        <button type="button" class="link cursor-pointer" data-demo-account="{{ $account->email }}">{{ $account->email }}</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layout.guest>
