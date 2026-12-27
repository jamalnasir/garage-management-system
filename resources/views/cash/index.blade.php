@php
    use App\Models\CashEntry;
    use App\Support\Money;

    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
    $spending = old('direction', CashEntry::OUT) === CashEntry::OUT;
@endphp

<x-layout.app title="Petty cash">
    <x-slot:heading>
        Petty cash
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $period->label() }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_23rem]">
        <div class="min-w-0">
            <x-period-picker :period="$period" route="cash.index" class="mb-5" />

            <div class="sheet overflow-x-auto">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Details</th>
                            <th class="amount">In</th>
                            <th class="amount">Out</th>
                            <th class="amount">Balance</th>
                            @can('manage-staff')
                                <th class="no-print"><span class="sr-only">Remove</span></th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $row)
                            @php
                                $entry = $row['entry'];
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap">{{ $entry->happened_on->format('j M Y') }}</td>
                                <td>
                                    {{ $entry->description }}
                                    <span class="block text-sm text-ink-soft">
                                        {{ collect([$entry->expense ? 'Expense: '.$entry->expense->category->label() : null, $entry->recordedBy?->name])->filter()->implode(', ') }}
                                    </span>
                                </td>
                                <td class="amount">@unless ($entry->isOut()) @money($entry->amount) @endunless</td>
                                <td class="amount">@if ($entry->isOut()) @money($entry->amount) @endif</td>
                                <td class="amount font-medium">@money($row['balance'])</td>
                                @can('manage-staff')
                                    <td class="no-print text-right">
                                        <form method="POST" action="{{ route('cash.destroy', $entry) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link cursor-pointer text-sm" data-confirm="Remove this entry?">Remove</button>
                                        </form>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                        <tr class="text-ink-soft">
                            <td class="whitespace-nowrap">{{ $period->from->format('j M Y') }}</td>
                            <td>In the tin at the start of the period</td>
                            <td></td>
                            <td></td>
                            <td class="amount">@money($opening)</td>
                            @can('manage-staff')
                                <td class="no-print"></td>
                            @endcan
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" class="font-medium">In and out for the period</td>
                            <td class="amount font-medium">@money($in)</td>
                            <td class="amount font-medium">@money($out)</td>
                            <td></td>
                            @can('manage-staff')
                                <td class="no-print"></td>
                            @endcan
                        </tr>
                    </tfoot>
                </table>
            </div>

            <p class="mt-4 max-w-[75ch] text-sm text-ink-soft">
                Only the petty cash tin. Cash from customers is recorded on their invoices.
            </p>
        </div>

        <aside class="no-print space-y-5">
            <section class="sheet p-5">
                <p class="text-sm text-ink-soft">Should be in the tin now</p>
                <p class="font-display text-3xl font-semibold tabular-nums">@money($balance)</p>
                <p class="mt-1 text-sm text-ink-soft">If the tin is short or over, record the difference.</p>
            </section>

            <form method="POST" action="{{ route('cash.store') }}" class="sheet space-y-4 p-5">
                @csrf
                <h2 class="text-xl">Record an entry</h2>

                <fieldset>
                    <legend class="sr-only">Direction</legend>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2">
                            <input type="radio" name="direction" value="out" class="size-4 accent-petrol" @checked($spending)>
                            Money out
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" name="direction" value="in" class="size-4 accent-petrol" @checked(! $spending)>
                            Money in
                        </label>
                    </div>
                </fieldset>

                <div class="grid grid-cols-2 gap-4">
                    <x-field name="amount" label="Amount">
                        <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" class="input" required>
                    </x-field>

                    <x-field name="happened_on" label="Date">
                        <input id="happened_on" name="happened_on" type="date" value="{{ old('happened_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="input" required>
                    </x-field>
                </div>

                <x-field name="description" label="What it was for, or where it came from">
                    <input id="description" name="description" type="text" value="{{ old('description') }}" class="input" placeholder="Tea and milk, or float from the bank" required>
                </x-field>

                <x-field name="category" label="For money out: also record as an expense" hint="Choose No for money moved to the bank.">
                    <select id="category" name="category" class="input">
                        <option value="">No</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}" @selected(old('category') === $category->value)>{{ $category->label() }}</option>
                        @endforeach
                    </select>
                </x-field>

                <button class="btn btn-primary">Record</button>
            </form>
        </aside>
    </div>
</x-layout.app>
