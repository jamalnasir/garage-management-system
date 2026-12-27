@php
    $entries = $jobCard->timeEntries;
    $mine = $entries->first(fn ($entry) => $entry->isRunning() && $entry->user_id === auth()->id());
    $sold = $jobCard->items->where('approval', '!==', App\Enums\Approval::Declined)->sum(fn ($item) => $item->quantity * ($item->hours ?? 0));
    $worked = $entries->sum->worked();
@endphp

<section class="sheet jump-target" id="time">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
        <h2 class="text-xl">Time on this job</h2>

        @can('work', $jobCard)
            @if ($mine)
                <form method="POST" action="{{ route('time-entries.stop', $mine) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-primary">Stop my clock</button>
                </form>
            @elseif ($jobCard->status->isOpen())
                <form method="POST" action="{{ route('job-cards.time-entries.store', $jobCard) }}">
                    @csrf
                    <button class="btn btn-plain">Start my clock</button>
                </form>
            @endif
        @endcan
    </div>

    <p class="px-5 pt-2 text-[0.9375rem]">
        <span class="font-medium">{{ App\Models\TimeEntry::format($worked) }}</span> worked
        @if ($sold > 0)
            against <span class="font-medium">{{ $sold + 0 }} h</span> sold
        @endif
        @if ($mine)
            <span class="ml-2 rounded bg-hivis px-1.5 text-sm font-medium">Your clock is running since {{ $mine->started_at->format('H:i') }}</span>
        @endif
    </p>

    @if ($entries->isEmpty())
        <p class="px-5 pt-1 pb-5 text-ink-soft">Nobody has clocked on to this job yet.</p>
    @else
        <div class="mt-3 overflow-x-auto border-t border-line">
            <table class="list">
                <thead>
                    <tr>
                        <th>Who</th>
                        <th>Started</th>
                        <th>Stopped</th>
                        <th class="amount">Time</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td>{{ $entry->user->name }}</td>
                            <td class="whitespace-nowrap">{{ $entry->started_at->format('j M, H:i') }}</td>
                            <td class="whitespace-nowrap">
                                @if ($entry->isRunning())
                                    <span class="rounded bg-hivis px-1.5 text-sm font-medium">Running</span>
                                @else
                                    {{ $entry->ended_at->format($entry->ended_at->isSameDay($entry->started_at) ? 'H:i' : 'j M, H:i') }}
                                @endif
                            </td>
                            <td class="amount">{{ App\Models\TimeEntry::format($entry->worked()) }}</td>
                            <td>
                                @can('manage-records')
                                    <div class="flex justify-end gap-3 text-sm">
                                        @if ($entry->isRunning() && $entry->user_id !== auth()->id())
                                            <form method="POST" action="{{ route('time-entries.stop', $entry) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="link cursor-pointer">Stop</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('time-entries.destroy', $entry) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link cursor-pointer" data-confirm="Remove this time entry?">Remove</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
