@php
    $locked = $jobCard->invoice !== null;
    $approvedTotal = $jobCard->items->where('approval', App\Enums\Approval::Approved)->sum->total;
    $canEdit = ! $locked && auth()->user()->can('manage-records');

    // The workshop sees what to do; prices and deposits are for the front desk.
    $seesMoney = auth()->user()->can('manage-records');
    $sent = $jobCard->estimateRevisions->last();
    $changedSinceSent = $sent && ! $locked && ! $sent->matches($jobCard);
@endphp

<section class="sheet jump-target" id="estimate">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
        <h2 class="text-xl">Estimate</h2>

        @can('manage-records')
            <div class="flex flex-wrap gap-2">
                @if ($locked)
                    @foreach ($jobCard->invoices as $issued)
                        <a href="{{ route('invoices.show', $issued) }}" class="btn btn-plain">Open {{ $issued->isExcess() ? 'excess invoice' : 'invoice' }} {{ $issued->number }}</a>
                    @endforeach
                @elseif ($jobCard->items->isNotEmpty())
                    <form method="POST" action="{{ route('job-cards.estimate.email', $jobCard) }}">
                        @csrf
                        @php
                            $canSend = filled($jobCard->customer->email)
                                || (app(App\Messaging\CustomerUpdates::class)->channel() !== null && $jobCard->customer->accepts_messages);
                        @endphp
                        <button class="btn btn-plain" @disabled(! $canSend)
                                @if (! $canSend) title="Add an email address to the customer first" @endif>
                            Send to customer
                        </button>
                    </form>
                    <a href="{{ route('job-cards.proforma', $jobCard) }}" class="btn btn-plain" target="_blank" rel="noopener">Proforma invoice</a>
                    @if ($approvedTotal > 0)
                        <a href="{{ route('job-cards.invoice.create', $jobCard) }}" class="btn btn-primary">Create invoice</a>
                    @endif
                @endif
            </div>
        @endcan
    </div>

    @error('estimate')
        <p class="field-error px-5">{{ $message }}</p>
    @enderror

    @if ($sent)
        <p class="px-5 pt-2 text-[0.9375rem] text-ink-soft">
            {{ $sent->number > 1 ? 'Revision '.$sent->number.' sent' : 'Sent' }} {{ $sent->updated_at->format('j M Y') }}@if ($sent->sent_to) to {{ $sent->sent_to }}@endif.
            @if ($locked)
            @elseif ($sent->isExpired())
                <span class="rounded bg-hivis px-1.5 font-medium text-ink">Ran out {{ $sent->valid_until->format('j M') }}</span>
                The customer can no longer approve it online. Send it again to renew it.
            @else
                Valid until {{ $sent->valid_until->format('j M Y') }}.
            @endif
            @if ($changedSinceSent)
                <span class="rounded bg-hivis px-1.5 font-medium text-ink">Changed since it was sent</span>
                Send it again so the customer has the new version.
            @endif
        </p>
    @endif

    @if ($jobCard->items->isEmpty())
        <p class="px-5 pt-3 pb-5 text-ink-soft">
            No work has been priced yet.
            @if ($canEdit)
                Add the labour and parts the job needs, then send the estimate to the customer.
            @endif
        </p>
    @else
        <div class="mt-3 overflow-x-auto border-t border-line">
            <table class="list">
                <thead>
                    <tr>
                        <th>Work</th>
                        <th class="amount">Qty</th>
                        @if ($seesMoney)
                            <th class="amount">Price</th>
                            <th class="amount">Total</th>
                        @endif
                        <th>Customer's answer</th>
                        @if ($canEdit)
                            <th><span class="sr-only">Actions</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobCard->items as $item)
                        <tr>
                            <td>
                                {{ $item->description }}
                                <span class="block text-sm text-ink-soft">
                                    {{ $item->kind->label() }}@if ($item->hours), {{ $item->hours + 0 }} h @endif @if (! $item->taxable), no {{ strtolower(config('garage.tax_label')) }}@endif @if ($item->part), {{ $item->isIssued() ? 'taken from stock '.$item->issued_at->format('j M') : ($item->part->on_hand + 0).' in stock' }}@endif
                                </span>
                                @if ($item->part && ! $locked && $item->approval !== App\Enums\Approval::Declined)
                                    @if (auth()->user()->can('work', $jobCard) || auth()->user()->can('manage-stock'))
                                        <form method="POST" action="{{ route($item->isIssued() ? 'items.return' : 'items.issue', $item) }}" class="mt-1">
                                            @csrf
                                            @if ($item->isIssued())
                                                @method('DELETE')
                                            @endif
                                            <button class="link cursor-pointer text-sm">{{ $item->isIssued() ? 'Return to stock' : 'Take from stock' }}</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                            <td class="amount">{{ $item->quantity + 0 }}</td>
                            @if ($seesMoney)
                                <td class="amount">@money($item->unit_price)</td>
                                <td class="amount">@money($item->total)</td>
                            @endif
                            <td>
                                <span class="approval approval-{{ $item->approval->value }}">{{ $item->approval->label() }}</span>
                                @if ($item->decided_at)
                                    <span class="block text-sm text-ink-soft">
                                        {{ $item->decided_via === App\Models\JobCardItem::VIA_CUSTOMER ? 'Online' : 'By staff' }},
                                        {{ $item->decided_at->format('j M H:i') }}
                                    </span>
                                @endif
                            </td>
                            @if ($canEdit)
                                <td>
                                    <div class="flex flex-wrap justify-end gap-x-3 gap-y-1 text-sm">
                                        @foreach (App\Enums\Approval::cases() as $approval)
                                            @continue($approval === $item->approval || $approval === App\Enums\Approval::Pending)
                                            <form method="POST" action="{{ route('items.decide', $item) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="approval" value="{{ $approval->value }}">
                                                <button class="link cursor-pointer">{{ $approval === App\Enums\Approval::Approved ? 'Approve' : 'Decline' }}</button>
                                            </form>
                                        @endforeach
                                        <a href="{{ route('items.edit', $item) }}" class="link">Edit</a>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                @if ($seesMoney)
                <tfoot>
                    <tr>
                        <td colspan="3" class="px-4 pt-3 text-right text-ink-soft">Estimate total</td>
                        <td class="amount px-4 pt-3">@money($jobCard->items->where('approval', '!==', App\Enums\Approval::Declined)->sum->total)</td>
                        <td colspan="2"></td>
                    </tr>
                    <tr>
                        <td colspan="3" class="px-4 pt-1 pb-4 text-right font-medium">Approved so far</td>
                        <td class="amount px-4 pt-1 pb-4 font-medium">@money($approvedTotal)</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if ($seesMoney)
            <x-tax-note class="px-5 pb-4" />
        @endif
    @endif

    @can('manage-records')
        @if ($jobCard->estimateRevisions->count() > 1 || $changedSinceSent)
            <details class="border-t border-line">
                <summary class="cursor-pointer px-5 py-3 text-[0.9375rem] font-medium">Versions sent to the customer ({{ $jobCard->estimateRevisions->count() }})</summary>
                <ol class="divide-y divide-line border-t border-line">
                    @foreach ($jobCard->estimateRevisions->reverse() as $revision)
                        <li class="px-5 py-3 text-[0.9375rem]">
                            <p>
                                <span class="font-medium">Revision {{ $revision->number }}</span>,
                                <span class="tabular-nums">@money($revision->total)</span>
                                <span class="text-ink-soft">sent {{ $revision->updated_at->format('j M Y') }}{{ $revision->sentBy ? ' by '.$revision->sentBy->name : '' }}</span>
                            </p>
                            <ul class="mt-1 text-ink-soft">
                                @foreach ($revision->lines as $line)
                                    <li>{{ $line['quantity'] + 0 }} × {{ $line['description'] }}, <span class="tabular-nums">@money($line['total'])</span></li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    @endcan

    @if ($seesMoney && ($jobCard->deposits->isNotEmpty() || $canEdit))
        <div class="border-t border-line p-5">
            <h3 class="font-medium">Deposit</h3>

            @if ($jobCard->deposits->isNotEmpty())
                <ul class="mt-2 space-y-1 text-[0.9375rem]">
                    @foreach ($jobCard->deposits as $deposit)
                        <li>
                            <span class="font-medium tabular-nums">@money($deposit->amount)</span>
                            {{ strtolower($deposit->method->label()) }}, {{ $deposit->paid_at->format('j M Y') }}@if ($deposit->reference), ref {{ $deposit->reference }}@endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-sm text-ink-soft">Deposits come off the invoice automatically when it is issued.</p>
            @endif

            @if ($canEdit)
                <form method="POST" action="{{ route('job-cards.deposits.store', $jobCard) }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="deposit-amount" class="field-label">Take a deposit</label>
                        <input id="deposit-amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" class="input w-32" required>
                    </div>
                    <div>
                        <label for="deposit-method" class="field-label">Paid by</label>
                        <select id="deposit-method" name="method" class="input">
                            @foreach (App\Enums\PaymentMethod::cases() as $method)
                                @continue($method === App\Enums\PaymentMethod::Online)
                                <option value="{{ $method->value }}">{{ $method->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn btn-plain">Record deposit</button>
                </form>
                @foreach ($errors->deposit->all() as $message)
                    <p class="field-error">{{ $message }}</p>
                @endforeach
            @endif
        </div>
    @endif

    @error('assistant')
        <p class="border-t border-line px-5 py-3 text-[0.9375rem] text-rust" role="alert">{{ $message }}</p>
    @enderror

    @if ($canEdit && ($assistantOn || filled($jobCard->suggested_work)))
        @php
            $suggested = $jobCard->suggested_work;
            $byId = $services->keyBy('id');
            $onEstimate = $jobCard->items->pluck('service_id')->filter()->all();
        @endphp

        <div class="border-t border-line p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="font-medium">
                    Suggested from the complaint
                    @if ($suggested)
                        <span class="ml-1 rounded bg-bench px-1.5 text-sm font-normal">Drafted by the assistant</span>
                    @endif
                </p>
                <div class="flex items-center gap-3">
                    @if ($suggested)
                        <form method="POST" action="{{ route('job-cards.suggested-work.destroy', $jobCard) }}">
                            @csrf
                            @method('DELETE')
                            <button class="link cursor-pointer text-sm">Dismiss</button>
                        </form>
                    @endif
                    @if ($assistantOn)
                        <form method="POST" action="{{ route('job-cards.suggested-work.store', $jobCard) }}">
                            @csrf
                            <button class="btn btn-plain py-1">{{ $suggested ? 'Suggest again' : 'Suggest work' }}</button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($suggested)
                @if (count($suggested['services']) > 0)
                    <ul class="mt-3 divide-y divide-line rounded-md border border-line text-[0.9375rem]">
                        @foreach ($suggested['services'] as $row)
                            @continue(! $byId->has($row['id']))
                            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2">
                                <span class="min-w-0">
                                    {{ $byId[$row['id']]->name }}
                                    <span class="text-ink-soft">@money($byId[$row['id']]->total())</span>
                                    @if ($row['reason'])
                                        <span class="block text-sm text-ink-soft">{{ $row['reason'] }}</span>
                                    @endif
                                </span>
                                @if (in_array($row['id'], $onEstimate, true))
                                    <span class="text-sm text-ink-soft">On the estimate</span>
                                @else
                                    <form method="POST" action="{{ route('job-cards.services.store', $jobCard) }}">
                                        @csrf
                                        <input type="hidden" name="service_id" value="{{ $row['id'] }}">
                                        <button class="btn btn-plain py-1">Add</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-[0.9375rem] text-ink-soft">Nothing on the price list fits this complaint.</p>
                @endif

                @if (count($suggested['checks']) > 0)
                    <p class="mt-3 text-sm font-medium">Worth checking first</p>
                    <ul class="mt-1 list-disc pl-5 text-[0.9375rem]">
                        @foreach ($suggested['checks'] as $check)
                            <li>{{ $check }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-sm text-ink-soft">A suggestion only. The technician's diagnosis decides what goes on the estimate.</p>
            @else
                <p class="mt-1 text-sm text-ink-soft">Matches what the customer reported to services on your price list.</p>
            @endif
        </div>
    @endif

    @if ($canEdit && $jobCard->items->isNotEmpty())
        @php
            $draft = session('summary_draft');
        @endphp

        @if ($assistantOn)
            <form id="summary-draft" method="POST" action="{{ route('job-cards.summary.draft', $jobCard) }}">@csrf</form>
        @endif

        <form method="POST" action="{{ route('job-cards.summary.update', $jobCard) }}" class="border-t border-line p-5">
            @csrf
            @method('PUT')

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label for="estimate_summary" class="font-medium">
                    In plain words, for the customer
                    @if ($draft)
                        <span class="ml-1 rounded bg-hivis px-1.5 text-sm font-normal">Draft from the assistant, not saved yet</span>
                    @endif
                </label>
                @if ($assistantOn)
                    <button type="submit" form="summary-draft" class="btn btn-plain py-1">{{ filled($jobCard->estimate_summary) || $draft ? 'Draft again' : 'Draft with the assistant' }}</button>
                @endif
            </div>

            <textarea id="estimate_summary" name="estimate_summary" rows="4" class="input mt-2" maxlength="3000" placeholder="A few sentences explaining what is wrong and what the work does.">{{ old('estimate_summary', $draft ?? $jobCard->estimate_summary) }}</textarea>
            @error('estimate_summary')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                <button class="btn btn-plain">Save</button>
                <span class="text-sm text-ink-soft">Shown above the estimate on the customer's page and in the email. {{ $draft ? 'Read the draft and correct it before saving.' : '' }}</span>
            </div>
        </form>
    @endif

    @if ($contracts->isNotEmpty())
        <div class="border-t border-line p-5">
            @foreach ($contracts as $contract)
                <div @class(['mt-5' => ! $loop->first])>
                    <p class="font-medium">
                        Covered by contract
                        @can('manage-records')
                            <a href="{{ route('contracts.show', $contract) }}" class="link">{{ $contract->number }}</a>
                        @else
                            {{ $contract->number }}
                        @endcan
                        <span class="font-normal text-ink-soft">{{ $contract->name }}, until {{ $contract->ends_on->format('j M Y') }}</span>
                    </p>

                    <ul class="mt-2 divide-y divide-line rounded-md border border-line text-[0.9375rem]">
                        @foreach ($contract->services as $covered)
                            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2">
                                <span>
                                    {{ $covered->name }}
                                    <span @class(['ml-1 text-sm', 'text-ink-soft' => $covered->remaining() > 0])>{{ $covered->remaining() > 0 ? $covered->remaining().' of '.$covered->quantity.' left' : 'Used up' }}</span>
                                </span>
                                @if ($canEdit && $covered->remaining() > 0)
                                    <form method="POST" action="{{ route('job-cards.contract-services.store', $jobCard) }}">
                                        @csrf
                                        <input type="hidden" name="contract_service_id" value="{{ $covered->id }}">
                                        <button class="btn btn-plain py-1">Add at no charge</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-sm text-ink-soft">{{ $contract->covers_parts ? 'The parts each service normally uses are free as well.' : 'Parts are not covered and are charged as usual.' }}</p>
                </div>
            @endforeach
            @error('contract_service_id')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>
    @endif

    @if ($canEdit && ($packages->isNotEmpty() || $services->isNotEmpty()))
        <div class="divide-y divide-line border-t border-line lg:flex lg:divide-x lg:divide-y-0">
    @endif

    @if ($canEdit && $packages->isNotEmpty())
        <form method="POST" action="{{ route('job-cards.packages.store', $jobCard) }}" class="flex flex-wrap items-end gap-3 p-5 lg:flex-1">
            @csrf
            <div class="min-w-0 flex-1 sm:max-w-md">
                <label for="package_id" class="field-label">Add a package</label>
                <select id="package_id" name="package_id" class="input" required>
                    <option value="">Choose a package</option>
                    @foreach ($packages as $package)
                        <option value="{{ $package->id }}">
                            {{ $package->name }}, {{ App\Support\Money::format($package->price + $package->partsPrice()) }}{{ $package->partsPrice() > 0 ? ' with parts' : '' }} ({{ $package->services->count() }} services)
                        </option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-plain">Add package</button>
            @error('package_id')
                <p class="field-error w-full">{{ $message }}</p>
            @enderror
        </form>
    @endif

    @if ($canEdit && $services->isNotEmpty())
        <form method="POST" action="{{ route('job-cards.services.store', $jobCard) }}" class="flex flex-wrap items-end gap-3 p-5 lg:flex-1">
            @csrf
            <div class="min-w-0 flex-1 sm:max-w-md">
                <label for="service_id" class="field-label">Add from the price list</label>
                <select id="service_id" name="service_id" class="input" required>
                    <option value="">Choose a service</option>
                    @foreach (App\Models\Service::grouped($services) as $category => $group)
                        @if ($category !== '')
                            <optgroup label="{{ $category }}">
                        @elseif (! $loop->first)
                            <optgroup label="Other">
                        @endif
                        @foreach ($group as $service)
                            <option value="{{ $service->id }}">
                                {{ $service->name }}, {{ App\Support\Money::format($service->total()) }}{{ $service->parts->isNotEmpty() ? ' with parts' : '' }}
                            </option>
                        @endforeach
                        @if ($category !== '' || ! $loop->first)
                            </optgroup>
                        @endif
                    @endforeach
                </select>
            </div>
            <button class="btn btn-plain">Add service</button>
            @error('service_id')
                <p class="field-error w-full">{{ $message }}</p>
            @enderror
        </form>
    @endif

    @if ($canEdit && ($packages->isNotEmpty() || $services->isNotEmpty()))
        </div>
    @endif

    @if ($canEdit)
        <form method="POST" action="{{ route('job-cards.items.store', $jobCard) }}" class="border-t border-line p-5">
            @csrf
            @if ($parts->isNotEmpty())
                <div class="mb-3 max-w-md">
                    <label for="part_id" class="field-label">Part from stock (optional)</label>
                    <select id="part_id" name="part_id" class="input" data-stock-part>
                        <option value="">Not from stock</option>
                        @foreach ($parts as $part)
                            <option value="{{ $part->id }}" data-name="{{ $part->name }}" data-price="{{ App\Support\Money::toInput($part->sell_price) }}" @selected((int) old('part_id') === $part->id)>
                                {{ $part->name }} ({{ $part->on_hand + 0 }} in stock)
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="grid gap-3 sm:grid-cols-[8rem_minmax(0,1fr)_5rem_8rem_auto] sm:items-end">
                <div>
                    <label for="kind" class="field-label">Type</label>
                    <select id="kind" name="kind" class="input">
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="description" class="field-label">Work or part</label>
                    <input id="description" name="description" type="text" value="{{ old('description') }}" class="input" placeholder="Replace front brake pads" required>
                </div>
                <div>
                    <label for="quantity" class="field-label">Qty</label>
                    <input id="quantity" name="quantity" type="number" step="0.01" min="0.01" value="{{ old('quantity', 1) }}" class="input" required>
                </div>
                <div>
                    <label for="unit_price" class="field-label">Price each</label>
                    <input id="unit_price" name="unit_price" type="number" step="0.01" min="0" value="{{ old('unit_price') }}" class="input" required>
                </div>
                <button class="btn btn-plain">Add line</button>
            </div>
            @if (config('garage.tax_rate') > 0)
                <label class="mt-3 flex items-center gap-2 text-[0.9375rem]">
                    <input type="checkbox" name="taxable" value="1" class="size-4 accent-petrol" @checked(old('taxable', true))>
                    {{ config('garage.tax_label') }} applies to this line
                </label>
            @endif
            @foreach (['part_id', 'kind', 'description', 'quantity', 'unit_price'] as $field)
                @error($field)
                    <p class="field-error">{{ $message }}</p>
                @enderror
            @endforeach
        </form>
    @elseif ($locked)
        <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">
            This job has been invoiced, so the estimate can no longer change.
        </p>
    @endif
</section>
