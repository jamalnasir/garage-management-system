<x-mail::message>
# Sign in to your account

Hello {{ $customer->name }},

Use the button below to see your vehicles, estimates, invoices and appointments with {{ config('garage.name') }}.

<x-mail::button :url="$url">
Sign in
</x-mail::button>

The link works once and for {{ $minutes }} minutes. If you did not ask for it, you can ignore this email; nobody can sign in without it.

{{ config('garage.name') }}
</x-mail::message>
