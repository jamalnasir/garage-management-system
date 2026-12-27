@props(['route', 'active' => false])

<a href="{{ route($route) }}"
   @if ($active) aria-current="page" @endif
   @class([
       'rounded-md px-2.5 py-2 text-[0.9375rem] font-medium whitespace-nowrap',
       'bg-white/12 text-white' => $active,
       'text-white/70 hover:bg-white/6 hover:text-white' => ! $active,
   ])>{{ $slot }}</a>
