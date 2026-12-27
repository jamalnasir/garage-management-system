{{-- The garage's name, with its logo when one has been uploaded. Used on pages customers see. --}}
<p {{ $attributes->class('flex items-center gap-3 font-display text-xl font-semibold') }}>
    @if (App\Support\Logo::exists())
        <img src="{{ App\Support\Logo::url() }}" alt="" class="max-h-12 max-w-40">
    @endif
    {{ config('garage.name') }}
</p>
