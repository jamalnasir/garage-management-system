<x-layout.app :title="'Invoice for '.$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}#estimate" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <div class="sheet mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <x-plate :registration="$jobCard->vehicle->registration" class="text-lg" />
                <span class="ml-2 font-medium">{{ $jobCard->vehicle->title }}</span>
            </div>
            <p class="text-sm text-ink-soft">{{ $jobCard->customer->name }}, {{ $jobCard->customer->phone }}</p>
        </div>

        @if ($pending > 0)
            <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
                {{ $pending }} {{ Str::plural('line', $pending) }} on the estimate still {{ $pending === 1 ? 'has' : 'have' }} no answer and will be left off this invoice.
            </p>
        @endif

        @if ($jobCard->isInsuranceClaim())
            @php
                $claimStatus = $jobCard->claim_status ?? App\Enums\ClaimStatus::Reported;
                $authorised = $jobCard->authorised_amount;
                $approved = (int) $lines->sum->total;
            @endphp

            @if ($claimStatus === App\Enums\ClaimStatus::Declined)
                <p class="mb-4 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]">
                    <span class="font-medium">The insurer declined this claim.</span>
                    To bill the owner instead, edit the job card and take the insurer off it before invoicing.
                </p>
            @elseif ($claimStatus !== App\Enums\ClaimStatus::Authorised)
                <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
                    <span class="font-medium">The insurer has not authorised this work yet.</span>
                    The claim is at "{{ $claimStatus->label() }}". You can still invoice, but the insurer may dispute it.
                </p>
            @elseif ($authorised !== null && $approved > $authorised)
                <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
                    <span class="font-medium">This is @money($approved - $authorised) more than the insurer authorised.</span>
                    They agreed to @money($authorised); the approved work comes to @money($approved) before any discount.
                </p>
            @endif
        @endif

        @if ($lines->isEmpty())
            <p class="sheet p-5">Nothing on this job card has been approved yet, so there is nothing to invoice.</p>
        @else
            <form method="POST" action="{{ route('job-cards.invoice.store', $jobCard) }}" class="sheet">
                @csrf

                <table class="list">
                    <thead>
                        <tr>
                            <th>Approved work</th>
                            <th class="amount">Qty</th>
                            <th class="amount">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td>{{ $line->description }}</td>
                                <td class="amount">{{ $line->quantity + 0 }}</td>
                                <td class="amount">@money($line->total)</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td colspan="2" class="text-right font-medium">Subtotal</td>
                            <td class="amount font-medium">@money($lines->sum->total)</td>
                        </tr>
                    </tbody>
                </table>

                <div class="space-y-4 border-t border-line p-5">
                    <x-field name="discount" label="Discount (optional)" class="max-w-xs"
                             :hint="config('garage.tax_rate') > 0 ? (config('garage.tax_inclusive') ? 'Prices include '.config('garage.tax_label').' at '.(config('garage.tax_rate') + 0).'%.' : config('garage.tax_label').' at '.(config('garage.tax_rate') + 0).'% is added after the discount.') : null">
                        <input id="discount" name="discount" type="number" step="0.01" min="0" value="{{ old('discount', $accountDiscount > 0 ? App\Support\Money::toInput($accountDiscount) : null) }}" class="input">
                    </x-field>
                    @if ($accountDiscount > 0)
                        <p class="-mt-2 text-sm text-ink-soft">Filled in with the account discount of {{ $jobCard->customer->discount_percent + 0 }}% agreed with {{ $jobCard->customer->name }}. Change it if this job is different.</p>
                    @endif

                    <x-field name="notes" label="Note on the invoice (optional)" hint="Printed at the bottom, for example warranty terms.">
                        <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes') }}</textarea>
                    </x-field>

                    @if ($jobCard->isInsuranceClaim())
                        <p class="rounded-md bg-bench px-4 py-3 text-[0.9375rem]">
                            This is an insurance job. <span class="font-medium">{{ $jobCard->insurer->name }}</span> is invoiced for the work,
                            less the @money($jobCard->excess) excess. {{ $jobCard->customer->name }} gets a separate invoice for the excess.
                        </p>
                    @endif

                    @error('invoice')
                        <p class="field-error">{{ $message }}</p>
                    @enderror

                    <div class="flex gap-2 pt-1">
                        <button class="btn btn-primary">Issue invoice</button>
                        <a href="{{ route('job-cards.show', $jobCard) }}#estimate" class="btn btn-plain">Cancel</a>
                    </div>
                </div>
            </form>
        @endif
    </div>
</x-layout.app>
