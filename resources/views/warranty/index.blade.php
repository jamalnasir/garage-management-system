@php
    use App\Models\TimeEntry;

    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
@endphp

<x-layout.app title="Warranty">
    <x-slot:heading>
        Warranty
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">Returns from {{ $period->label() }}</span>
    </x-slot:heading>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_23rem]">
        <div class="min-w-0 space-y-5">
            <x-period-picker :period="$period" route="warranty.index" />

            <section class="sheet overflow-x-auto">
                <div class="px-5 pt-5">
                    <h2 class="text-xl">Work that came back</h2>
                    <p class="mt-1 max-w-[70ch] text-[0.9375rem] text-ink-soft">Open a job to record why it came back.</p>
                </div>

                @if ($returns->isEmpty())
                    <p class="px-5 pt-3 pb-5 text-ink-soft">No warranty returns in this period.</p>
                @else
                    <table class="list mt-3">
                        <thead>
                            <tr>
                                <th>Came back</th>
                                <th>Job</th>
                                <th>Original work</th>
                                <th>Cause</th>
                                <th class="amount">Parts cost</th>
                                <th class="amount">Time spent</th>
                                <th>Supplier</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($returns as $job)
                                @php
                                    $minutes = $job->timeEntries->sum(fn ($entry) => $entry->worked());
                                @endphp
                                <tr>
                                    <td class="whitespace-nowrap">{{ $job->created_at->format('j M Y') }}</td>
                                    <td>
                                        <a href="{{ route('job-cards.show', $job) }}#warranty" class="link">{{ $job->number }}</a>
                                        <span class="block text-sm text-ink-soft">{{ $job->vehicle->registration }}</span>
                                    </td>
                                    <td>
                                        @if ($job->warrantyInvoice)
                                            <a href="{{ route('invoices.show', $job->warrantyInvoice) }}" class="link">{{ $job->warrantyInvoice->number }}</a>
                                            <span class="block text-sm text-ink-soft">
                                                {{ $job->warrantyInvoice->issued_at->format('j M Y') }}{{ $job->warrantyInvoice->jobCard->technician ? ', '.$job->warrantyInvoice->jobCard->technician->name : '' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($job->warranty_cause)
                                            {{ $job->warranty_cause->label() }}
                                        @else
                                            <span class="rounded bg-hivis px-1.5 font-medium">Not recorded</span>
                                        @endif
                                    </td>
                                    <td class="amount">@if ($job->partsCost() > 0) @money($job->partsCost()) @endif</td>
                                    <td class="amount">{{ $minutes > 0 ? TimeEntry::format($minutes) : '' }}</td>
                                    <td>
                                        @if ($job->warranty_recovery)
                                            {{ $job->warrantySupplier?->name }}
                                            <span class="block text-sm text-ink-soft">
                                                {{ $job->warranty_recovery->label() }}@if ($job->warranty_recovered > 0), @money($job->warranty_recovered)@endif
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="font-medium">{{ $returns->count() }} {{ Str::plural('return', $returns->count()) }}</td>
                                <td class="amount font-medium">@money($cost)</td>
                                <td></td>
                                <td class="font-medium">@if ($recovered > 0) @money($recovered) recovered @endif</td>
                            </tr>
                        </tfoot>
                    </table>
                    <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">Parts cost is what the garage paid for the parts used on the return.</p>
                @endif
            </section>

            <section class="sheet">
                <div class="px-5 pt-5">
                    <h2 class="text-xl">Is it still under warranty?</h2>
                    <form method="GET" class="mt-3 flex flex-wrap items-end gap-2">
                        @foreach ($period->preset ? ['period' => $period->preset] : $range as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="min-w-0 flex-1 sm:max-w-xs">
                            <label for="q" class="field-label">Registration</label>
                            <input id="q" name="q" type="search" value="{{ $term }}" class="input" placeholder="ABC 123">
                        </div>
                        <button class="btn btn-plain">Check</button>
                    </form>
                </div>

                @if ($covered === null)
                    <div class="pb-5"></div>
                @elseif ($covered->isEmpty())
                    <p class="px-5 pt-3 pb-5 text-ink-soft">Nothing on a vehicle matching "{{ $term }}" is under warranty.</p>
                @else
                    <ul class="mt-4 divide-y divide-line border-t border-line text-[0.9375rem]">
                        @foreach ($covered as $item)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-2.5">
                                <span>
                                    {{ $item->description }}
                                    <span class="block text-sm text-ink-soft">
                                        {{ $item->invoice->jobCard->vehicle->registration }},
                                        <a href="{{ route('invoices.show', $item->invoice) }}" class="link">{{ $item->invoice->number }}</a>
                                        of {{ $item->invoice->issued_at->format('j M Y') }}
                                    </span>
                                </span>
                                <span class="whitespace-nowrap">until {{ $item->warranty_until->format('j M Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-5">
            @if ($byCause->isNotEmpty())
                <section class="sheet p-5">
                    <h2 class="text-xl">Why it came back</h2>
                    <ul class="mt-3 space-y-2.5 text-[0.9375rem]">
                        @foreach ($byCause as $row)
                            <li>
                                <span class="flex items-baseline justify-between gap-3">
                                    <span>{{ $row['label'] }}</span>
                                    <span class="font-medium tabular-nums">{{ $row['jobs'] }}</span>
                                </span>
                                <span class="meter mt-1 block" aria-hidden="true"><span style="width: {{ round($row['jobs'] / $returns->count() * 100) }}%"></span></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="sheet">
                <h2 class="px-5 pt-5 text-xl">Claims on suppliers to chase</h2>
                @if ($toChase->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">Nothing is waiting on a supplier.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line text-[0.9375rem]">
                        @foreach ($toChase as $job)
                            <li class="px-5 py-2.5">
                                <a href="{{ route('job-cards.show', $job) }}#warranty" class="link">{{ $job->number }}</a>
                                <span class="text-ink-soft">{{ $job->vehicle->registration }}</span>
                                <span class="block text-sm text-ink-soft">
                                    {{ $job->warrantySupplier?->name }}: {{ strtolower($job->warranty_recovery->label()) }}@if ($job->partsCost() > 0), parts cost @money($job->partsCost())@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</x-layout.app>
