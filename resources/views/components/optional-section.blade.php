@props(['title', 'hint' => null, 'open' => false])

{{-- A part of a form most people skip. It stays folded away until it is
     needed, and opens by itself when it already holds something. --}}
<details {{ $attributes->class('rounded-md border border-line') }} @if ($open) open @endif>
    <summary class="cursor-pointer px-4 py-3">
        <span class="font-medium">{{ $title }}</span>
        @if ($hint)
            <span class="ml-2 text-sm text-ink-soft">{{ $hint }}</span>
        @endif
    </summary>

    <div class="border-t border-line p-4">
        {{ $slot }}
    </div>
</details>
