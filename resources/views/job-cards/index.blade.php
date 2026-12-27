<x-layout.app title="Job cards">
    <x-slot:actions>
        @can('manage-records')
            <a href="{{ route('job-cards.create') }}" class="btn btn-primary">Check in a vehicle</a>
        @endcan
    </x-slot:actions>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <label for="q" class="sr-only">Search job cards</label>
        <input id="q" name="q" type="search" value="{{ request('q') }}" class="input max-w-xs" placeholder="Number, registration or customer">

        <label for="status" class="sr-only">Status</label>
        <select id="status" name="status" class="input w-auto">
            <option value="">Any status</option>
            @foreach (App\Enums\JobStatus::cases() as $option)
                <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
            @endforeach
        </select>

        <button class="btn btn-plain">Search</button>
    </form>

    <div class="sheet overflow-x-auto">
        @if ($jobCards->isEmpty())
            <p class="p-6 text-ink-soft">
                @if (request()->hasAny(['q', 'status']))
                    No job cards match. Try a shorter search, or clear the status filter.
                @else
                    No job cards yet. Open one when a vehicle comes in.
                @endif
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Job card</th>
                        <th>Vehicle</th>
                        <th>Customer</th>
                        <th>Technician</th>
                        <th>Status</th>
                        <th>Opened</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobCards as $jobCard)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('job-cards.show', $jobCard) }}" class="link">{{ $jobCard->number }}</a></td>
                            <td>
                                <x-plate :registration="$jobCard->vehicle->registration" />
                                <span class="ml-2">{{ $jobCard->vehicle->title }}</span>
                            </td>
                            <td>{{ $jobCard->customer->name }}</td>
                            <td @class(['text-ink-soft' => ! $jobCard->technician])>{{ $jobCard->technician?->name ?? 'Unassigned' }}</td>
                            <td><x-status :status="$jobCard->status" /></td>
                            <td class="whitespace-nowrap text-ink-soft">{{ $jobCard->created_at->format('j M Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $jobCards->links() }}</div>
</x-layout.app>
