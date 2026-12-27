<nav class="mb-5 flex gap-1 border-b border-line text-[0.9375rem] font-medium" aria-label="Appointments">
    @php
        $tabs = [
            'Upcoming' => [route('appointments.index'), request()->routeIs('appointments.index') && ! request()->boolean('past')],
            'Requests' => [route('booking-requests.index'), request()->routeIs('booking-requests.*')],
                        'Service due' => [route('service-due.index'), request()->routeIs('service-due.*')],
            'Past' => [route('appointments.index', ['past' => 1]), request()->routeIs('appointments.index') && request()->boolean('past')],
        ];
    @endphp

    @foreach ($tabs as $label => [$url, $current])
        <a href="{{ $url }}"
           @if ($current) aria-current="page" @endif
           @class(['-mb-px border-b-2 px-3 py-2', 'border-petrol text-ink' => $current, 'border-transparent text-ink-soft hover:text-ink' => ! $current])>
            {{ $label }}
            @if ($label === 'Requests' && $bookingRequestCount > 0)
                <span class="ml-1 rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $bookingRequestCount }}</span>
            @endif
        </a>
    @endforeach
</nav>
