@props(['period', 'route', 'params' => []])

{{-- Choose the span of days a page covers: a preset, or two dates. Extra
     filters go in the slot and sit beside the dates. --}}
@php
    $url = fn (array $query) => route($route, [...$params, ...$query]);
@endphp

<form method="GET" action="{{ $url([]) }}" {{ $attributes->class('no-print flex flex-wrap items-end gap-x-4 gap-y-3') }}>
    <div class="flex flex-wrap rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
        @foreach (App\Support\ReportPeriod::PRESETS as $key => $label)
            <a href="{{ $url(['period' => $key]) }}"
               @if ($period->preset === $key) aria-current="true" @endif
               @class(['rounded px-3 py-1.5 whitespace-nowrap', 'bg-ink text-white' => $period->preset === $key, 'text-ink-soft hover:text-ink' => $period->preset !== $key])>{{ $label }}</a>
        @endforeach
    </div>

    <div class="flex flex-wrap items-end gap-2">
        <div>
            <label for="from" class="field-label">From</label>
            <input id="from" name="from" type="date" value="{{ $period->from->toDateString() }}" class="input py-1.5">
        </div>
        <div>
            <label for="to" class="field-label">To</label>
            <input id="to" name="to" type="date" value="{{ $period->to->toDateString() }}" class="input py-1.5">
        </div>
        {{ $slot }}
        <button class="btn btn-plain">Show</button>
    </div>
</form>
