@php
    use App\Models\TimeEntry;
@endphp

<x-layout.app title="Attendance">
    <x-slot:heading>
        Attendance
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $day->isToday() ? 'Today, ' : '' }}{{ $day->format('l j F Y') }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('attendance.index', ['date' => $day->subDay()->toDateString()]) }}" class="btn btn-plain">Day before</a>
        @unless ($day->isToday())
            <a href="{{ route('attendance.index') }}" class="btn btn-plain">Today</a>
        @endunless
        <a href="{{ route('attendance.index', ['date' => $day->addDay()->toDateString()]) }}" class="btn btn-plain">Day after</a>
        <form method="GET" class="flex items-center gap-2">
            <label for="date" class="sr-only">Go to a date</label>
            <input id="date" name="date" type="date" value="{{ $day->toDateString() }}" class="input py-1.5">
            <button class="btn btn-plain">Go</button>
        </form>
    </x-slot:actions>

    <p class="mb-4 max-w-[75ch] text-ink-soft">
        Technicians clock in and out from the board. Correct a time here, or mark leave and sickness; leave entered ahead comes off that day on the planner.
    </p>

    @if ($errors->any())
        <div class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-3" role="alert">
            <p class="font-medium">Nothing was saved.</p>
            <ul class="mt-1 list-disc pl-5 text-[0.9375rem]">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="sheet">
        @if ($technicians->isEmpty())
            <p class="p-6 text-ink-soft">No technicians are set up. Add them under Staff, with the role Technician.</p>
        @else
            <div class="hidden gap-x-6 border-b border-line px-5 py-2 text-sm text-ink-soft lg:grid lg:grid-cols-[14rem_minmax(0,1fr)]" aria-hidden="true">
                <span>Technician</span>
                <span class="grid gap-3 sm:grid-cols-[11rem_7.5rem_7.5rem_minmax(0,1fr)]">
                    <span>Day</span>
                    <span>In</span>
                    <span>Out</span>
                    <span>Note</span>
                </span>
            </div>

            <ul class="divide-y divide-line">
                @foreach ($technicians as $technician)
                    @php
                        $record = $attendance->get($technician->id);
                    @endphp
                    <li class="grid gap-x-6 gap-y-3 px-5 py-4 lg:grid-cols-[14rem_minmax(0,1fr)] lg:items-end">
                        <div class="text-[0.9375rem]">
                            <a href="{{ route('technicians.show', [$technician, 'week' => $day->toDateString()]) }}" class="link font-medium">{{ $technician->name }}</a>
                            <p class="text-sm text-ink-soft">
                                @if (! $record)
                                    Not recorded
                                @elseif ($record->status->isAway())
                                    <span class="rounded bg-hivis px-1.5 font-medium text-ink">{{ $record->status->label() }}</span>
                                @elseif ($record->isClockedIn())
                                    {{ $day->isToday() ? 'In since '.$record->clocked_in_at->format('H:i') : 'Did not clock out' }}
                                @elseif ($record->minutes() > 0)
                                    {{ TimeEntry::format($record->minutes()) }} at work
                                @else
                                    At work, no times entered
                                @endif
                            </p>
                        </div>

                        <form method="POST" action="{{ route('attendance.update', $technician) }}" class="grid gap-3 sm:grid-cols-[11rem_7.5rem_7.5rem_minmax(0,1fr)_auto] sm:items-end">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">

                            <div>
                                <label for="status-{{ $technician->id }}" class="field-label lg:sr-only">Day</label>
                                <select id="status-{{ $technician->id }}" name="status" class="input py-1.5">
                                    <option value="">Not recorded</option>
                                    @foreach ($statuses as $status)
                                        <option value="{{ $status->value }}" @selected($record?->status === $status)>{{ $status->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="in-{{ $technician->id }}" class="field-label lg:sr-only">In</label>
                                <input id="in-{{ $technician->id }}" name="clocked_in" type="time" value="{{ $record?->clocked_in_at?->format('H:i') }}" class="input py-1.5">
                            </div>
                            <div>
                                <label for="out-{{ $technician->id }}" class="field-label lg:sr-only">Out</label>
                                <input id="out-{{ $technician->id }}" name="clocked_out" type="time" value="{{ $record?->clocked_out_at?->format('H:i') }}" class="input py-1.5">
                            </div>
                            <div>
                                <label for="note-{{ $technician->id }}" class="field-label lg:sr-only">Note</label>
                                <input id="note-{{ $technician->id }}" name="note" type="text" value="{{ $record?->note }}" class="input py-1.5" maxlength="255">
                            </div>
                            <button class="btn btn-plain">Save</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layout.app>
