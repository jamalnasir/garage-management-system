@php
    use App\Support\Money;

    $payer = $jobCard->insurer ?? $jobCard->customer;
    $validUntil = $jobCard->latestEstimate?->valid_until;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Proforma {{ $jobCard->number }}</title>
    @include('pdf._styles')
    <style>
        .parties td { vertical-align: top; width: 50%; padding-bottom: 8mm; }
        .plate { border: 1px solid #17212b; padding: 0.5mm 2mm; font-weight: bold; letter-spacing: 0.5pt; }
    </style>
</head>
<body>
    @include('pdf._header', ['kind' => 'Proforma invoice', 'reference' => $jobCard->number, 'date' => now()])

    <table class="parties">
        <tr>
            <td>
                <div class="label">Prepared for</div>
                <div><strong>{{ $payer->name }}</strong></div>
                <div>{{ $payer->phone }}</div>
                @if ($payer->address)
                    <div>{{ $payer->address }}</div>
                @endif
                @if ($payer->tax_number)
                    <div class="muted">{{ config('garage.tax_label') }} registration {{ $payer->tax_number }}</div>
                @endif
            </td>
            <td>
                @if ($jobCard->insurer)
                    <div class="label">Insured</div>
                    <div>{{ $jobCard->customer->name }}{{ $jobCard->claim_number ? ', claim '.$jobCard->claim_number : '' }}</div>
                    <div style="height: 2mm;"></div>
                @endif
                <div class="label">Vehicle</div>
                <div><span class="plate">{{ $jobCard->vehicle->registration }}</span></div>
                <div style="margin-top: 1.5mm;">{{ $jobCard->vehicle->title }}</div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>Work proposed</th>
                <th class="right">Qty</th>
                <th class="right">Price</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $item)
                <tr>
                    <td>{{ $item->description }} <span class="muted">({{ strtolower($item->kind->label()) }}{{ $totals->rate > 0 && ! $item->taxable ? ', no '.strtolower(config('garage.tax_label')) : '' }})</span></td>
                    <td class="right">{{ $item->quantity + 0 }}</td>
                    <td class="right">{{ Money::format($item->unit_price) }}</td>
                    <td class="right">{{ Money::format($item->total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="right">{{ Money::format($totals->subtotal) }}</td>
        </tr>
        @if ($totals->rate > 0 && ! $totals->inclusive)
            <tr>
                <td class="muted">{{ config('garage.tax_label') }} {{ $totals->rate + 0 }}%</td>
                <td class="right">{{ Money::format($totals->tax) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total</td>
            <td class="right">{{ Money::format($totals->total) }}</td>
        </tr>
        @if ($totals->rate > 0 && $totals->inclusive)
            <tr>
                <td class="muted">Includes {{ config('garage.tax_label') }} {{ $totals->rate + 0 }}%</td>
                <td class="right muted">{{ Money::format($totals->tax) }}</td>
            </tr>
        @endif
        @if ($deposits > 0)
            <tr>
                <td class="muted">Deposit received</td>
                <td class="right">-{{ Money::format($deposits) }}</td>
            </tr>
            <tr>
                <td><strong>Still to pay</strong></td>
                <td class="right"><strong>{{ Money::format(max(0, $totals->total - $deposits)) }}</strong></td>
            </tr>
        @endif
    </table>

    <div class="muted" style="margin-top: 10mm; padding-top: 4mm; border-top: 1px solid #d3d9df;">
        This is a proforma invoice, not a {{ strtolower(config('garage.invoice_title')) }}. It shows what the work is expected to cost.
        The invoice is issued when the work is done and may differ if the work changes.
        @if ($validUntil && ! $validUntil->isBefore(today()))
            These prices hold until {{ $validUntil->format('j F Y') }}.
        @endif
    </div>
</body>
</html>
