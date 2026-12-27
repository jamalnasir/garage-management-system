<x-layout.app title="Complaints">
    <x-slot:actions>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            <a href="{{ route('complaints.index') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $all, 'text-ink-soft hover:text-ink' => $all])>Open ({{ $openCount }})</a>
            <a href="{{ route('complaints.index', ['all' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $all, 'text-ink-soft hover:text-ink' => ! $all])>All</a>
        </div>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        Record a complaint from the customer's page.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($complaints->isEmpty())
            <p class="p-6 text-ink-soft">{{ $all ? 'No complaints have been recorded.' : 'No open complaints.' }}</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Received</th>
                        <th>Customer</th>
                        <th>Complaint</th>
                        <th>Job</th>
                        <th>State</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($complaints as $complaint)
                        <tr>
                            <td class="whitespace-nowrap">
                                {{ $complaint->received_on->format('j M Y') }}
                                @if ($complaint->isOpen())
                                    <span class="block text-sm text-ink-soft">{{ $complaint->received_on->isToday() ? 'Today' : $complaint->received_on->diffForHumans(today(), ['syntax' => Carbon\CarbonInterface::DIFF_ABSOLUTE]).' ago' }}</span>
                                @endif
                            </td>
                            <td><a href="{{ route('customers.show', $complaint->customer) }}" class="link">{{ $complaint->customer->name }}</a></td>
                            <td class="max-w-md"><a href="{{ route('complaints.show', $complaint) }}" class="link">{{ Str::limit($complaint->details, 110) }}</a>@if ($complaint->from_customer)<span class="block text-sm text-ink-soft">Sent by the customer online</span>@endif</td>
                            <td class="whitespace-nowrap">
                                @if ($complaint->jobCard)
                                    <a href="{{ route('job-cards.show', $complaint->jobCard) }}" class="link">{{ $complaint->jobCard->number }}</a>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($complaint->isOpen())
                                    <span class="rounded bg-hivis px-1.5 font-medium">Open</span>
                                @else
                                    <span class="text-ink-soft">Resolved {{ $complaint->resolved_at->format('j M') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $complaints->links() }}</div>
</x-layout.app>
