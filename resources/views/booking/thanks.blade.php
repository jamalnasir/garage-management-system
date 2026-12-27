<x-layout.guest title="Request received" :wide="true">
    <x-brand />

    <h1 class="mt-6 text-3xl leading-tight">We have your request</h1>
    <p class="mt-3 max-w-[60ch]">
        Thank you. This is not a confirmed booking yet: we will check the diary and confirm the time, or call you to agree another.
    </p>
    @if (config('garage.phone'))
        <p class="mt-3 text-ink-soft">Need it sooner? Call us on {{ config('garage.phone') }}.</p>
    @endif
</x-layout.guest>
