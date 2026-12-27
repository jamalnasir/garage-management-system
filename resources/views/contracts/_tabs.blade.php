<nav class="mb-5 flex gap-1 border-b border-line text-[0.9375rem] font-medium" aria-label="Contracts">
    @foreach (['Contracts sold' => [route('contracts.index'), request()->routeIs('contracts.*')], 'Plans on offer' => [route('contract-plans.index'), request()->routeIs('contract-plans.*')]] as $label => [$url, $current])
        <a href="{{ $url }}"
           @if ($current) aria-current="page" @endif
           @class(['-mb-px border-b-2 px-3 py-2', 'border-petrol text-ink' => $current, 'border-transparent text-ink-soft hover:text-ink' => ! $current])>{{ $label }}</a>
    @endforeach
</nav>
