<x-layout.guest :title="'Invoice '.$invoice->number" :wide="true">
    <x-brand />

    <h1 class="mt-6 text-3xl leading-tight">Invoice {{ $invoice->number }}</h1>
    <p class="mt-2">
        <x-plate :registration="$invoice->jobCard->vehicle->registration" />
        <span class="ml-2 text-ink-soft">{{ $invoice->jobCard->vehicle->title }}, {{ $invoice->issued_at->format('j F Y') }}</span>
    </p>

    @error('payment')
        <p class="mt-6 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5" role="alert">{{ $message }}</p>
    @enderror

    <section class="sheet mt-6 p-5">
        <p class="text-sm text-ink-soft">{{ $invoice->isPaid() ? 'Paid' : 'Balance due' }}</p>
        <p class="font-display text-4xl font-semibold tabular-nums">@money($invoice->balance())</p>
        <p class="mt-1 text-sm text-ink-soft">
            @if ($invoice->isPaid())
                Thank you. Nothing more is owed on this invoice.
            @elseif ($invoice->due_on && ! $invoice->due_on->isSameDay($invoice->issued_at))
                Due by {{ $invoice->due_on->format('j F Y') }}.
            @else
                Due when you collect the vehicle.
            @endif
        </p>

        <div class="mt-4 flex flex-wrap gap-2">
            @if ($canPayOnline)
                <form method="POST" action="{{ $payUrl }}">
                    @csrf
                    <button class="btn btn-primary px-5 py-2.5 text-base">Pay @money($invoice->balance()) by card</button>
                </form>
            @endif
            <a href="{{ $pdfUrl }}" class="btn btn-plain px-5 py-2.5 text-base" target="_blank" rel="noopener">Download PDF</a>
        </div>

        @if ($canPayOnline)
            <p class="mt-3 text-sm text-ink-soft">Card payments are handled by Stripe. Your card details are not seen or stored by the garage.</p>
        @endif
    </section>

    <section class="sheet mt-5">
        <table class="list">
            <thead>
                <tr>
                    <th>Work carried out</th>
                    <th class="amount">Qty</th>
                    <th class="amount">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="amount">{{ $item->quantity + 0 }}</td>
                        <td class="amount">@money($item->total)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <dl class="ml-auto grid max-w-xs grid-cols-2 gap-y-1.5 border-t border-line p-5">
            <dt class="text-ink-soft">Subtotal</dt>
            <dd class="amount">@money($invoice->subtotal)</dd>
            @if ($invoice->discount > 0)
                <dt class="text-ink-soft">Discount</dt>
                <dd class="amount">−@money($invoice->discount)</dd>
            @endif
            @if ($invoice->tax_rate > 0 && ! $invoice->tax_inclusive)
                <dt class="text-ink-soft">{{ $invoice->tax_label }} {{ $invoice->tax_rate + 0 }}%</dt>
                <dd class="amount">@money($invoice->tax)</dd>
            @endif
            <dt class="font-medium">Total</dt>
            <dd class="amount font-medium">@money($invoice->total)</dd>
            @if ($invoice->tax_rate > 0 && $invoice->tax_inclusive)
                <dt class="text-sm text-ink-soft">Includes {{ $invoice->tax_label }} {{ $invoice->tax_rate + 0 }}%</dt>
                <dd class="amount text-sm text-ink-soft">@money($invoice->tax)</dd>
            @endif
            @if ($invoice->excess_deducted > 0)
                <dt class="text-ink-soft">Less policy excess</dt>
                <dd class="amount">−@money($invoice->excess_deducted)</dd>
            @endif
            @foreach ($invoice->creditNotes as $creditNote)
                <dt class="text-ink-soft">Credit note {{ $creditNote->number }}</dt>
                <dd class="amount">−@money($creditNote->amount)</dd>
            @endforeach
            @foreach ($invoice->payments as $payment)
                <dt class="text-ink-soft">Paid {{ $payment->paid_at->format('j M') }}</dt>
                <dd class="amount">−@money($payment->amount)</dd>
            @endforeach
        </dl>
    </section>

    @if ($invoice->warranty_until)
        @if ($invoice->hasMixedWarranty())
            <div class="mt-5 text-sm text-ink-soft">
                <p>Our guarantee on this invoice:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($invoice->items as $item)
                        <li>{{ $item->description }}: {{ $item->warranty_until ? 'until '.$item->warranty_until->format('j F Y') : 'not guaranteed' }}</li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="mt-5 text-sm text-ink-soft">Our work on this invoice is guaranteed until {{ $invoice->warranty_until->format('j F Y') }}.</p>
        @endif
    @endif

    <p class="mt-5 text-sm text-ink-soft">
        Questions about this invoice? Call the garage{{ config('garage.phone') ? ' on '.config('garage.phone') : '' }}.
    </p>
</x-layout.guest>
