@props(['marks' => [], 'editable' => false])

{{-- Top view of a car. Marks are placed by percentage so they stay put at any size. --}}
<div {{ $attributes->class('relative mx-auto w-44 select-none') }} dir="ltr" @if ($editable) data-damage-diagram @endif>
    <svg viewBox="0 0 200 420" class="block h-auto w-full" role="img" aria-label="Top view of the vehicle, front at the top">
        <g fill="none" stroke="var(--color-ink)" stroke-width="3" stroke-linejoin="round">
            <rect x="34" y="14" width="132" height="392" rx="52" fill="var(--color-paper)" />
            <path d="M52 132 Q100 104 148 132 L140 178 Q100 166 60 178 Z" />
            <path d="M60 300 Q100 312 140 300 L146 338 Q100 356 54 338 Z" />
            <path d="M50 186 V292 M150 186 V292" stroke-width="2" />
            <path d="M34 150 L16 158 V170 L34 166 M166 150 L184 158 V170 L166 166" />
        </g>
        <g fill="var(--color-ink)">
            <rect x="22" y="66" width="12" height="52" rx="5" />
            <rect x="166" y="66" width="12" height="52" rx="5" />
            <rect x="22" y="298" width="12" height="52" rx="5" />
            <rect x="166" y="298" width="12" height="52" rx="5" />
        </g>
        <text x="100" y="54" text-anchor="middle" font-size="15" fill="var(--color-ink-soft)">Front</text>
    </svg>

    <div class="absolute inset-0" data-marks>
        @foreach ($marks ?? [] as $i => $mark)
            <span class="absolute flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-rust text-xs font-semibold text-white"
                  style="left: {{ $mark['x'] }}%; top: {{ $mark['y'] }}%">{{ $i + 1 }}</span>
        @endforeach
    </div>
</div>
