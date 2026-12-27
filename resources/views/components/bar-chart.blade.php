@props(['series', 'label'])

@php
    use App\Support\Money;

    $width = 720;
    $height = 220;
    $left = 64;
    $top = 10;
    $bottom = 26;
    $plotWidth = $width - $left;
    $plotHeight = $height - $top - $bottom;

    // Round the axis up to a tidy figure so the gridlines land on round amounts.
    $peak = max(1, collect($series)->max('amount') / 100);
    $magnitude = 10 ** floor(log10($peak));
    $ceiling = (int) (ceil($peak / $magnitude * 2) / 2 * $magnitude * 100);

    $count = max(1, count($series));
    $slot = $plotWidth / $count;
    $barWidth = max(2, min(32, $slot - 2));
    $labelEvery = (int) ceil($count / 7);
@endphp

<figure {{ $attributes }} data-chart>
    <div class="relative">
        <svg viewBox="0 0 {{ $width }} {{ $height }}" class="block h-auto w-full" role="img" aria-label="{{ $label }}">
            @foreach ([0, 0.5, 1] as $step)
                @php
                    $y = $top + $plotHeight * (1 - $step);
                @endphp
                <line x1="{{ $left }}" x2="{{ $width }}" y1="{{ $y }}" y2="{{ $y }}" stroke="var(--color-line)" stroke-width="1" />
                <text x="{{ $left - 8 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="var(--color-ink-soft)">{{ Money::format((int) ($ceiling * $step)) }}</text>
            @endforeach

            @foreach ($series as $i => $point)
                @php
                    $x = $left + $slot * $i + ($slot - $barWidth) / 2;
                    $barHeight = $point['amount'] > 0 ? max(2, $plotHeight * $point['amount'] / $ceiling) : 0;
                    $y = $top + $plotHeight - $barHeight;
                    $radius = min(4, $barWidth / 2, $barHeight);
                @endphp

                @if ($barHeight > 0)
                    <path fill="var(--color-petrol)"
                          d="M{{ $x }},{{ $y + $barHeight }} V{{ $y + $radius }} Q{{ $x }},{{ $y }} {{ $x + $radius }},{{ $y }} H{{ $x + $barWidth - $radius }} Q{{ $x + $barWidth }},{{ $y }} {{ $x + $barWidth }},{{ $y + $radius }} V{{ $y + $barHeight }} Z" />
                @endif

                @if ($i % $labelEvery === 0)
                    <text x="{{ $left + $slot * $i + $slot / 2 }}" y="{{ $height - 8 }}" text-anchor="middle" font-size="11" fill="var(--color-ink-soft)">{{ $point['label'] }}</text>
                @endif

                <rect x="{{ $left + $slot * $i }}" y="{{ $top }}" width="{{ $slot }}" height="{{ $plotHeight }}" fill="transparent"
                      data-bar data-label="{{ $point['label'] }}" data-value="{{ Money::format($point['amount']) }}">
                    <title>{{ $point['label'] }}: {{ Money::format($point['amount']) }}</title>
                </rect>
            @endforeach
        </svg>

        <div class="pointer-events-none absolute top-0 hidden rounded-md bg-ink px-2.5 py-1.5 text-sm whitespace-nowrap text-white" data-tooltip></div>
    </div>
</figure>
