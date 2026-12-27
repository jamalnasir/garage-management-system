@props(['status'])

<span {{ $attributes->class(['status', 'tone-'.$status->value]) }}>{{ $status->label() }}</span>
