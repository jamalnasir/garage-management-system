@props(['change', 'days'])

{{-- How a figure compares with the same number of days just before. A
     swing of several times over says little as a percentage, so it is
     put in words instead. --}}
@php
    $before = "the {$days} ".Str::plural('day', $days).' before';
@endphp

@if ($change === null)
    <span class="text-sm text-ink-soft">Nothing to compare with in {{ $before }}</span>
@elseif ($change === 0)
    <span class="text-sm text-ink-soft">Same as {{ $before }}</span>
@else
    <span @class(['text-sm font-medium', 'trend-up' => $change > 0, 'trend-down' => $change < 0])>
        <span aria-hidden="true">{{ $change > 0 ? '▲' : '▼' }}</span>
        @if (abs($change) > 200)
            Well {{ $change > 0 ? 'up' : 'down' }}
        @else
            {{ abs($change) }}% {{ $change > 0 ? 'up' : 'down' }}
        @endif
    </span>
    <span class="text-sm text-ink-soft">on {{ $before }}</span>
@endif
