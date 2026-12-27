<x-layout.app title="Expenses">
    <x-slot:actions>
        <a href="{{ route('expenses.create') }}" class="btn btn-primary">Record an expense</a>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <a href="{{ route('expenses.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-plain" aria-label="Previous month">Earlier</a>
        <h2 class="text-xl">{{ $month->format('F Y') }}</h2>
        @unless ($month->isSameMonth(now()))
            <a href="{{ route('expenses.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-plain" aria-label="Next month">Later</a>
        @endunless
    </div>

    @if ($expenses->isEmpty())
        <p class="sheet p-6 text-ink-soft">
            No expenses recorded for {{ $month->format('F Y') }}. Record rent, wages, tools and other costs here. Parts bought for stock go under Deliveries instead.
        </p>
    @else
        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="sheet overflow-x-auto">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>What for</th>
                            <th>Paid</th>
                            <th class="amount">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                            <tr>
                                <td class="whitespace-nowrap">{{ $expense->spent_on->format('j M') }}</td>
                                <td>
                                    <a href="{{ route('expenses.edit', $expense) }}" class="link">{{ $expense->description }}</a>
                                    <span class="block text-sm text-ink-soft">
                                        {{ $expense->category->label() }}@if ($expense->paid_to), {{ $expense->paid_to }}@endif
                                        @if ($expense->receipt_path)
                                            <a href="{{ route('expenses.receipt', $expense) }}" class="link ml-1" target="_blank" rel="noopener">Receipt</a>
                                        @endif
                                    </span>
                                </td>
                                <td class="whitespace-nowrap text-ink-soft">{{ $expense->method->label() }}</td>
                                <td class="amount">@money($expense->amount)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <section class="sheet p-5">
                <h2 class="text-xl">By category</h2>
                <dl class="mt-3 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5">
                    @foreach ($byCategory as $category => $total)
                        <dt class="text-ink-soft">{{ App\Enums\ExpenseCategory::from($category)->label() }}</dt>
                        <dd class="amount">@money($total)</dd>
                    @endforeach
                    <dt class="mt-1 border-t border-line pt-2 font-medium">Total for the month</dt>
                    <dd class="amount mt-1 border-t border-line pt-2 font-medium">@money($expenses->sum('amount'))</dd>
                </dl>
            </section>
        </div>
    @endif
</x-layout.app>
