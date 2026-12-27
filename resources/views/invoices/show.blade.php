<x-layout.app :title="$invoice->number">
    <x-slot:back>
        <a href="{{ route('invoices.index') }}" class="link">Invoices</a>
    </x-slot:back>

    <x-slot:actions>
        <form method="POST" action="{{ route('invoices.email', $invoice) }}">
            @csrf
            <button class="btn btn-plain" @disabled(blank($invoice->customer->email))
                    @if (blank($invoice->customer->email)) title="Add an email address to the customer first" @endif>
                Email to customer
            </button>
        </form>
        <a href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-primary" target="_blank" rel="noopener">Open PDF</a>
    </x-slot:actions>

    @if ($invoice->kind !== App\Models\Invoice::STANDARD)
        <p class="mb-5 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]">
            @if ($invoice->isExcess())
                The owner's policy excess on an insurance job{{ $invoice->claim_number ? ', claim '.$invoice->claim_number : '' }}.
            @else
                Billed to the insurer for {{ $invoice->jobCard->customer->name }}'s vehicle{{ $invoice->claim_number ? ', claim '.$invoice->claim_number : '' }}.
            @endif
            @if ($sibling)
                The {{ $sibling->isExcess() ? 'excess invoice' : "insurer's invoice" }} is
                <a href="{{ route('invoices.show', $sibling) }}" class="link">{{ $sibling->number }}</a>.
            @endif
        </p>
    @endif

    @error('invoice')
        <p class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="sheet">
            <div class="flex flex-wrap items-start justify-between gap-4 p-5">
                <div>
                    <p class="font-medium">{{ $invoice->customer->name }}</p>
                    <p class="text-sm text-ink-soft">{{ $invoice->customer->phone }}</p>
                    <p class="mt-2">
                        <x-plate :registration="$invoice->jobCard->vehicle->registration" />
                        <span class="ml-2">{{ $invoice->jobCard->vehicle->title }}</span>
                    </p>
                    @if ($invoice->jobCard->order_number)
                        <p class="mt-1 text-sm text-ink-soft">Customer's order number {{ $invoice->jobCard->order_number }}</p>
                    @endif
                </div>
                <dl class="text-sm sm:text-right">
                    <dt class="text-ink-soft">Issued</dt>
                    <dd>{{ $invoice->issued_at->format('j M Y') }}@if ($invoice->issuedBy) by {{ $invoice->issuedBy->name }}@endif</dd>
                    @if ($invoice->due_on)
                        <dt class="mt-2 text-ink-soft">Due</dt>
                        <dd>{{ $invoice->due_on->isSameDay($invoice->issued_at) ? 'On collection' : $invoice->due_on->format('j M Y') }}</dd>
                    @endif
                    <dt class="mt-2 text-ink-soft">Job card</dt>
                    <dd><a href="{{ route('job-cards.show', $invoice->jobCard) }}" class="link">{{ $invoice->jobCard->number }}</a></dd>
                </dl>
            </div>

            <div class="overflow-x-auto border-t border-line">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Work</th>
                            <th class="amount">Qty</th>
                            <th class="amount">Price</th>
                            <th class="amount">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoice->items as $item)
                            <tr>
                                <td>
                                    {{ $item->description }}
                                    <span class="block text-sm text-ink-soft">{{ $item->kind->label() }}@if ($invoice->tax_rate > 0 && ! $item->taxable), no {{ strtolower($invoice->tax_label) }}@endif</span>
                                </td>
                                <td class="amount">{{ $item->quantity + 0 }}</td>
                                <td class="amount">@money($item->unit_price)</td>
                                <td class="amount">@money($item->total)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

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
                    <dt class="text-ink-soft">Less excess paid by the owner</dt>
                    <dd class="amount">−@money($invoice->excess_deducted)</dd>
                @endif
                @foreach ($invoice->creditNotes as $creditNote)
                    <dt class="text-ink-soft">
                        <a href="{{ route('credit-notes.pdf', $creditNote) }}" class="link" target="_blank" rel="noopener">{{ $creditNote->number }}</a>
                        <span class="block text-sm">{{ $creditNote->reason }}</span>
                    </dt>
                    <dd class="amount">−@money($creditNote->amount)</dd>
                @endforeach
                @if ($invoice->creditNotes->isNotEmpty() || $invoice->excess_deducted > 0)
                    <dt class="font-medium">Now due</dt>
                    <dd class="amount font-medium">@money($invoice->amountDue())</dd>
                @endif
            </dl>

            @if ($invoice->warranty_until)
                <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">
                    @if ($invoice->hasMixedWarranty())
                        Guaranteed:
                        {{ $invoice->items->map(fn ($item) => $item->description.' '.($item->warranty_until ? 'until '.$item->warranty_until->format('j M Y').($item->isUnderWarranty() ? '' : ' (expired)') : 'not guaranteed'))->implode('; ') }}.
                    @else
                        Work guaranteed until {{ $invoice->warranty_until->format('j M Y') }}{{ $invoice->isUnderWarranty() ? '' : ' (expired)' }}.
                    @endif
                </p>
            @endif

            @if ($invoice->notes)
                <p class="max-w-[70ch] border-t border-line p-5 text-[0.9375rem] whitespace-pre-line text-ink-soft">{{ $invoice->notes }}</p>
            @endif
        </section>

        <aside class="space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">{{ $invoice->paymentStatus() }}</h2>
                <p class="mt-1 font-display text-4xl font-semibold tabular-nums">@money($invoice->balance())</p>
                <p class="text-sm text-ink-soft">
                    @if ($invoice->refundDue() > 0)
                        Nothing left to pay. The garage owes the customer @money($invoice->refundDue()) back.
                    @elseif ($invoice->isPaid())
                        Nothing left to pay.
                    @else
                        still to pay of @money($invoice->amountDue())@if ($invoice->due_on && ! $invoice->due_on->isSameDay($invoice->issued_at)), due {{ $invoice->due_on->format('j M Y') }}@endif
                    @endif
                </p>

                @if ($invoice->isOverdue())
                    <div class="mt-4 border-t border-line pt-4">
                        <p class="text-sm text-ink-soft">
                            @if ($invoice->reminders_sent > 0)
                                Reminded {{ $invoice->reminders_sent }} {{ Str::plural('time', $invoice->reminders_sent) }}, last on {{ $invoice->reminded_at->format('j M Y') }}.
                            @else
                                Overdue since {{ $invoice->due_on->format('j M Y') }}. No reminder has been sent.
                            @endif
                        </p>
                        <form method="POST" action="{{ route('invoices.reminder', $invoice) }}" class="mt-2">
                            @csrf
                            <button class="btn btn-plain" @disabled(blank($invoice->customer->email)) @if (blank($invoice->customer->email)) title="Add an email address to the customer first" @endif>Send a payment reminder</button>
                        </form>
                    </div>
                @endif

                @unless ($invoice->isPaid())
                    <form method="POST" action="{{ route('invoices.payments.store', $invoice) }}" class="mt-5 space-y-3 border-t border-line pt-5">
                        @csrf

                        <x-field name="amount" label="Amount received">
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ $errors->credit->any() ? App\Support\Money::toInput($invoice->balance()) : old('amount', App\Support\Money::toInput($invoice->balance())) }}" class="input" required>
                        </x-field>

                        <x-field name="method" label="Paid by">
                            <select id="method" name="method" class="input">
                                @foreach ($methods as $method)
                                    <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>

                        <x-field name="reference" label="Reference (optional)" hint="Card slip or transfer number.">
                            <input id="reference" name="reference" type="text" value="{{ old('reference') }}" class="input">
                        </x-field>

                        <button class="btn btn-primary w-full">Record payment</button>
                    </form>
                @endunless
            </section>

            @if ($invoice->payments->isNotEmpty())
                <section class="sheet p-5">
                    <h2 class="text-xl">Payments</h2>
                    <ul class="mt-3 space-y-3">
                        @foreach ($invoice->payments as $payment)
                            <li class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-medium tabular-nums">@money($payment->amount)</p>
                                    <p class="text-sm text-ink-soft">
                                        {{ $payment->method->label() }}, {{ $payment->paid_at->format('j M Y') }}@if ($payment->reference), ref {{ $payment->reference }}@endif
                                    </p>
                                </div>
                                @can('manage-staff')
                                    <form method="POST" action="{{ route('payments.destroy', $payment) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="link cursor-pointer text-sm" data-confirm="Remove this payment? The invoice will show it as unpaid again.">Remove</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="sheet p-5">
                <h2 class="text-xl">Customer's link</h2>
                <p class="mt-1 text-sm text-ink-soft">
                    Opens this invoice for the customer without signing in{{ app(App\Payments\PaymentGateway::class)->isConfigured() ? ', with a button to pay by card' : '' }}. It works for 60 days.
                </p>
                <label for="customer-link" class="sr-only">Link to the customer's invoice page</label>
                <input id="customer-link" type="text" readonly value="{{ $customerLink }}" class="input mt-3 text-sm" onfocus="this.select()">
                @php
                    $whatsapp = App\Support\WhatsApp::link($invoice->customer->phone, "Hello {$invoice->customer->name}, here is your invoice {$invoice->number} from ".config('garage.name').": {$customerLink}");
                @endphp
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" class="link mt-2 inline-block text-sm" target="_blank" rel="noopener">Send on WhatsApp</a>
                @endif
            </section>

            @can('manage-staff')
                @if ($invoice->amountDue() > 0)
                    <section class="sheet p-5">
                        <h2 class="text-xl">Credit note</h2>
                        <p class="mt-1 text-sm text-ink-soft">Takes money off this invoice after it was issued, for a goodwill gesture or work that was billed by mistake.</p>

                        <form method="POST" action="{{ route('invoices.credit-notes.store', $invoice) }}" class="mt-3 space-y-3">
                            @csrf
                            <div>
                                <label for="credit-amount" class="field-label">Amount to credit</label>
                                <input id="credit-amount" name="amount" type="number" step="0.01" min="0.01" value="{{ $errors->credit->any() ? old('amount') : '' }}" class="input" required>
                            </div>
                            <div>
                                <label for="credit-reason" class="field-label">Reason</label>
                                <input id="credit-reason" name="reason" type="text" value="{{ $errors->credit->any() ? old('reason') : '' }}" class="input" required>
                            </div>
                            @foreach ($errors->credit->all() as $message)
                                <p class="field-error">{{ $message }}</p>
                            @endforeach
                            <button class="btn btn-plain">Issue credit note</button>
                        </form>
                    </section>
                @endif
            @endcan

            @can('manage-staff')
                @if ($invoice->payments->isEmpty() && $invoice->creditNotes->isEmpty())
                    <form method="POST" action="{{ route('invoices.destroy', $invoice) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-danger" data-confirm="Cancel invoice {{ $invoice->number }}? It is removed and the job card can be billed again.">Cancel this invoice</button>
                    </form>
                @endif
            @endcan
        </aside>
    </div>
</x-layout.app>
