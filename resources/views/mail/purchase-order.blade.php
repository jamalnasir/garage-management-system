<x-mail::message>
# Purchase order {{ $order->number }}

Hello {{ $order->supplier->name }},

Please supply the parts on the attached order.

<x-mail::table>
| Part | Qty |
|:-----|----:|
@foreach ($order->items as $item)
| {{ $item->part->name }}{{ $item->part->sku ? ' ('.$item->part->sku.')' : '' }} | {{ $item->quantity + 0 }} |
@endforeach
</x-mail::table>

@if ($order->expected_on)
We would like them by {{ $order->expected_on->format('j F Y') }}.

@endif
@if ($order->notes)
{{ $order->notes }}

@endif
If anything is unavailable or the price has changed, reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }} before sending.

{{ config('garage.name') }}
</x-mail::message>
