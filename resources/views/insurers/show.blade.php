<x-layout.app :title="$insurer->name">
    <x-slot:back>
        <a href="{{ route('insurers.index') }}" class="link">Insurers</a>
    </x-slot:back>

    <x-slot:actions>
        <a href="tel:{{ $insurer->phone }}" class="btn btn-plain">Call {{ $insurer->phone }}</a>
        <a href="{{ route('insurers.edit', $insurer) }}" class="btn btn-plain">Edit</a>
    </x-slot:actions>

    @error('customer')
        <p class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <section class="sheet mb-5">
        <dl class="grid divide-line sm:grid-cols-3 sm:divide-x">
            <div class="p-5">
                <dt class="text-sm text-ink-soft">Claims in the workshop</dt>
                <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">{{ $openClaims }}</dd>
            </div>
            <div class="border-t border-line p-5 sm:border-t-0">
                <dt class="text-sm text-ink-soft">Owes the garage</dt>
                <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">@money($statement->total())</dd>
                <dd class="text-sm text-ink-soft">on {{ $statement->invoices->count() }} {{ Str::plural('invoice', $statement->invoices->count()) }}</dd>
            </div>
            <div class="border-t border-line p-5 sm:border-t-0">
                <dt class="text-sm text-ink-soft">Overdue</dt>
                <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">@money($statement->overdue())</dd>
                <dd class="text-sm text-ink-soft">Pays in {{ $insurer->payment_terms_days }} days</dd>
            </div>
        </dl>

        @if ($statement->invoices->isNotEmpty())
            <div class="flex flex-wrap gap-2 border-t border-line p-5">
                <a href="{{ route('customers.statement', $insurer) }}" class="btn btn-plain" target="_blank" rel="noopener">Open statement</a>
                <form method="POST" action="{{ route('customers.statement.email', $insurer) }}">
                    @csrf
                    <button class="btn btn-plain" @disabled(blank($insurer->email)) @if (blank($insurer->email)) title="Add a claims email first" @endif>Email statement</button>
                </form>
            </div>
        @endif
    </section>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <section class="sheet overflow-x-auto">
            <h2 class="px-5 pt-5 text-xl">Claims</h2>

            @if ($claims->isEmpty())
                <p class="p-5 text-ink-soft">No claim work for this insurer yet. Choose them under Insurance claim when checking a vehicle in.</p>
            @else
                <table class="list mt-3 border-t border-line">
                    <thead>
                        <tr>
                            <th>Claim</th>
                            <th>Vehicle and owner</th>
                            <th>Job</th>
                            <th class="amount">Excess</th>
                            <th>Invoice</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($claims as $claim)
                            <tr>
                                <td>
                                    {{ $claim->claim_number ?? 'No number' }}
                                    <span class="block text-sm text-ink-soft">{{ $claim->created_at->format('j M Y') }}</span>
                                    @if ($claim->status->isOpen() && ! $claim->invoice)
                                        <span class="block text-sm">
                                            <span @class(['rounded px-1.5', 'bg-hivis font-medium' => $claim->claim_status !== App\Enums\ClaimStatus::Authorised, 'bg-bench' => $claim->claim_status === App\Enums\ClaimStatus::Authorised])>{{ ($claim->claim_status ?? App\Enums\ClaimStatus::Reported)->label() }}</span>
                                            @if ($claim->authorised_amount !== null)
                                                <span class="text-ink-soft">@money($claim->authorised_amount)</span>
                                            @endif
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <x-plate :registration="$claim->vehicle->registration" />
                                    <span class="block text-sm text-ink-soft">{{ $claim->customer->name }}</span>
                                </td>
                                <td>
                                    <a href="{{ route('job-cards.show', $claim) }}" class="link">{{ $claim->number }}</a>
                                    <x-status :status="$claim->status" class="block" />
                                </td>
                                <td class="amount">@money($claim->excess)</td>
                                <td class="whitespace-nowrap">
                                    @if ($claim->invoice)
                                        <a href="{{ route('invoices.show', $claim->invoice) }}" class="link">{{ $claim->invoice->number }}</a>
                                        <span class="block text-sm">
                                            @if ($claim->invoice->isPaid())
                                                <span class="text-ink-soft">Paid</span>
                                            @elseif ($claim->invoice->isOverdue())
                                                <span class="rounded bg-hivis px-1.5 font-medium">@money($claim->invoice->balance()) overdue</span>
                                            @else
                                                @money($claim->invoice->balance()) to pay
                                            @endif
                                        </span>
                                    @else
                                        <span class="text-ink-soft">Not invoiced yet</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="px-5 pb-4">{{ $claims->links() }}</div>
            @endif
        </section>

        <section class="sheet p-5">
            <h2 class="text-xl">Contact</h2>
            <dl class="mt-3 space-y-3 text-[0.9375rem]">
                <div>
                    <dt class="text-sm text-ink-soft">Claims phone</dt>
                    <dd><a href="tel:{{ $insurer->phone }}" class="link">{{ $insurer->phone }}</a></dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Claims email</dt>
                    <dd class="break-words">{{ $insurer->email ?? 'Not recorded' }}</dd>
                </div>
                @if ($insurer->address)
                    <div>
                        <dt class="text-sm text-ink-soft">Address</dt>
                        <dd>{{ $insurer->address }}</dd>
                    </div>
                @endif
                @if ($insurer->tax_number)
                    <div>
                        <dt class="text-sm text-ink-soft">Tax registration number</dt>
                        <dd>{{ $insurer->tax_number }}</dd>
                    </div>
                @endif
                @if ($insurer->notes)
                    <div>
                        <dt class="text-sm text-ink-soft">Notes</dt>
                        <dd class="whitespace-pre-line">{{ $insurer->notes }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    </div>
</x-layout.app>
