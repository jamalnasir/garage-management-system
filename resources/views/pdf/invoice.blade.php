@php
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #17212b; line-height: 1.45; }
        h1 { font-size: 20pt; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #526070; }
        .right { text-align: right; }
        .head td { vertical-align: top; padding-bottom: 10mm; }
        .parties td { vertical-align: top; width: 50%; padding-bottom: 8mm; }
        .label { font-size: 8.5pt; color: #526070; }
        .lines th { text-align: left; font-size: 8.5pt; color: #526070; font-weight: normal; padding: 2mm 0; border-bottom: 1px solid #17212b; }
        .lines td { padding: 2.5mm 0; border-bottom: 1px solid #d3d9df; }
        .lines th.right, .lines td.right { text-align: right; }
        .totals { width: 45%; margin-left: 55%; margin-top: 4mm; }
        .totals td { padding: 1mm 0; }
        .totals .grand td { font-weight: bold; font-size: 11.5pt; border-top: 1px solid #17212b; padding-top: 2.5mm; }
        .plate { border: 1px solid #17212b; padding: 0.5mm 2mm; font-weight: bold; letter-spacing: 0.5pt; }
        .notes { margin-top: 10mm; padding-top: 4mm; border-top: 1px solid #d3d9df; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                @if ($logo = App\Support\Logo::dataUri())
                    <img src="{{ $logo }}" alt="" style="max-height: 18mm; max-width: 60mm; margin-bottom: 3mm;"><br>
                @endif
                <h1>{{ config('garage.name') }}</h1>
                @if (config('garage.address'))
                    <div class="muted">{{ config('garage.address') }}</div>
                @endif
                @if (config('garage.phone'))
                    <div class="muted">{{ config('garage.phone') }}</div>
                @endif
                @if ($invoice->seller_tax_number)
                    <div class="muted">{{ $invoice->tax_label }} registration {{ $invoice->seller_tax_number }}</div>
                @endif
            </td>
            <td class="right">
                <div class="label">{{ $invoice->isExcess() ? 'Excess invoice' : config('garage.invoice_title') }}</div>
                <div style="font-size: 14pt; font-weight: bold;">{{ $invoice->number }}</div>
                <div class="muted">{{ $invoice->issued_at->format('j F Y') }}</div>
                @if ($invoice->due_on && ! $invoice->due_on->isSameDay($invoice->issued_at))
                    <div class="muted">Due {{ $invoice->due_on->format('j F Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Billed to</div>
                <div><strong>{{ $invoice->customer->name }}</strong></div>
                <div>{{ $invoice->customer->phone }}</div>
                @if ($invoice->customer->address)
                    <div>{{ $invoice->customer->address }}</div>
                @endif
                @if ($invoice->customer->tax_number)
                    <div class="muted">{{ $invoice->tax_label }} registration {{ $invoice->customer->tax_number }}</div>
                @endif
            </td>
            <td>
                @if ($invoice->kind === App\Models\Invoice::INSURER)
                    <div class="label">Insured</div>
                    <div>{{ $invoice->jobCard->customer->name }}{{ $invoice->claim_number ? ', claim '.$invoice->claim_number : '' }}</div>
                    <div style="height: 2mm;"></div>
                @endif
                <div class="label">Vehicle</div>
                <div><span class="plate">{{ $invoice->jobCard->vehicle->registration }}</span></div>
                <div style="margin-top: 1.5mm;">{{ $invoice->jobCard->vehicle->title }}</div>
                <div class="muted">
                    Job card {{ $invoice->jobCard->number }}@if ($invoice->jobCard->odometer !== null), odometer {{ number_format($invoice->jobCard->odometer) }}@endif
                </div>
                @if ($invoice->jobCard->order_number)
                    <div class="muted">Your order number {{ $invoice->jobCard->order_number }}</div>
                @endif
                @if ($invoice->jobCard->vehicle->fleet_number)
                    <div class="muted">Unit {{ $invoice->jobCard->vehicle->fleet_number }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>Work carried out</th>
                <th class="right">Qty</th>
                <th class="right">Price</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }} <span class="muted">({{ strtolower($item->kind->label()) }}{{ $invoice->tax_rate > 0 && ! $item->taxable ? ', no '.strtolower($invoice->tax_label) : '' }})</span></td>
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
            <td class="right">{{ Money::format($invoice->subtotal) }}</td>
        </tr>
        @if ($invoice->discount > 0)
            <tr>
                <td class="muted">Discount</td>
                <td class="right">-{{ Money::format($invoice->discount) }}</td>
            </tr>
        @endif
        @if ($invoice->tax_rate > 0 && ! $invoice->tax_inclusive)
            <tr>
                <td class="muted">{{ $invoice->tax_label }} {{ $invoice->tax_rate + 0 }}%</td>
                <td class="right">{{ Money::format($invoice->tax) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total</td>
            <td class="right">{{ Money::format($invoice->total) }}</td>
        </tr>
        @if ($invoice->tax_rate > 0 && $invoice->tax_inclusive)
            <tr>
                <td class="muted">Includes {{ $invoice->tax_label }} {{ $invoice->tax_rate + 0 }}%</td>
                <td class="right muted">{{ Money::format($invoice->tax) }}</td>
            </tr>
        @endif
        @if ($invoice->excess_deducted > 0)
            <tr>
                <td class="muted">Less policy excess, payable by the insured</td>
                <td class="right">-{{ Money::format($invoice->excess_deducted) }}</td>
            </tr>
            <tr>
                <td><strong>Payable by the insurer</strong></td>
                <td class="right"><strong>{{ Money::format($invoice->total - $invoice->excess_deducted) }}</strong></td>
            </tr>
        @endif
        @foreach ($invoice->creditNotes as $creditNote)
            <tr>
                <td class="muted">Credit note {{ $creditNote->number }}</td>
                <td class="right">-{{ Money::format($creditNote->amount) }}</td>
            </tr>
        @endforeach
        @if ($invoice->amountPaid() > 0 || $invoice->creditNotes->isNotEmpty())
            <tr>
                <td class="muted">Paid</td>
                <td class="right">{{ Money::format($invoice->amountPaid()) }}</td>
            </tr>
            <tr>
                <td><strong>Balance due</strong></td>
                <td class="right"><strong>{{ Money::format($invoice->balance()) }}</strong></td>
            </tr>
        @endif
    </table>

    @if ($invoice->warranty_until)
        @if ($invoice->hasMixedWarranty())
            <div class="muted" style="margin-top: 8mm;">
                Our guarantee on this invoice:
                @foreach ($invoice->items as $item)
                    <div>{{ $item->description }}: {{ $item->warranty_until ? 'until '.$item->warranty_until->format('j F Y') : 'not guaranteed' }}</div>
                @endforeach
            </div>
        @else
            <div class="muted" style="margin-top: 8mm;">Our work on this invoice is guaranteed until {{ $invoice->warranty_until->format('j F Y') }}.</div>
        @endif
    @endif

    @if ($invoice->notes)
        <div class="notes muted">{!! nl2br(e($invoice->notes)) !!}</div>
    @endif
</body>
</html>
