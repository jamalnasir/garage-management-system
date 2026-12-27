@php
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $order->number }}</title>
    @include('pdf._styles')
</head>
<body>
    @include('pdf._header', ['kind' => 'Purchase order', 'reference' => $order->number, 'date' => $order->created_at])

    <div class="label">To</div>
    <div><strong>{{ $order->supplier->name }}</strong></div>
    @if ($order->supplier->address)
        <div>{{ $order->supplier->address }}</div>
    @endif
    @if ($order->expected_on)
        <div class="muted" style="margin-top: 2mm;">Please deliver by {{ $order->expected_on->format('j F Y') }}.</div>
    @endif

    <table class="lines" style="margin-top: 8mm;">
        <thead>
            <tr>
                <th>Part</th>
                <th>Part number</th>
                <th class="right">Quantity</th>
                <th class="right">Cost each</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->part->name }}</td>
                    <td>{{ $item->part->sku }}</td>
                    <td class="right">{{ $item->quantity + 0 }}</td>
                    <td class="right">{{ Money::format($item->unit_cost) }}</td>
                    <td class="right">{{ Money::format($item->total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr class="grand">
            <td>Order total</td>
            <td class="right">{{ Money::format($order->total) }}</td>
        </tr>
    </table>

    @if ($order->notes)
        <div class="muted" style="margin-top: 10mm; padding-top: 4mm; border-top: 1px solid #d3d9df;">{!! nl2br(e($order->notes)) !!}</div>
    @endif
</body>
</html>
