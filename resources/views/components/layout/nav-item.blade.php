@props(['route', 'active' => false, 'hint' => null])

<a href="{{ route($route) }}"
   @if ($active) aria-current="page" @endif
   @class(['nav-item', 'is-active' => $active])>
    <span class="flex items-center gap-2 font-medium">{{ $slot }}</span>
    @if ($hint)
        <span class="nav-item-hint">{{ $hint }}</span>
    @endif
</a>
