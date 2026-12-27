@props(['label', 'active' => false, 'badge' => 0])

{{-- A menu entry that opens a short list. On a phone the list is always
     shown under its heading; on a wider screen it drops down on click. --}}
<div class="nav-group" data-nav-group>
    <button type="button" aria-expanded="false" data-nav-toggle
            @class([
                'nav-group-button flex w-full cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-2 text-[0.9375rem] font-medium whitespace-nowrap',
                'bg-white/12 text-white' => $active,
                'text-white/70 hover:bg-white/6 hover:text-white' => ! $active,
            ])>
        {{ $label }}
        @if ($badge > 0)
            <span class="rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $badge }}</span>
        @endif
        <svg class="nav-group-caret size-3.5 opacity-70" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" /></svg>
    </button>

    <div class="nav-group-panel" data-nav-panel>
        {{ $slot }}
    </div>
</div>
