@php
    use App\Models\TimeEntry;
    use App\Support\Capacity;

    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
    $keep = fn (array $with) => array_filter([...($period->preset ? ['period' => $period->preset] : $range), 'skill' => $skill, ...$with]);
    $hours = fn (int $minutes) => $minutes > 0 ? Capacity::hours($minutes / 60) : '';
@endphp

<x-layout.app title="Technicians">
    <x-slot:heading>
        Technicians
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $period->label() }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('attendance.index') }}" class="btn btn-plain">Today's attendance</a>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
    </x-slot:actions>

    <x-period-picker :period="$period" route="technicians.index" :params="array_filter(['skill' => $skill])" class="mb-5">
        @if ($skills->isNotEmpty())
            <div>
                <label for="skill" class="field-label">Skill</label>
                <select id="skill" name="skill" class="input py-1.5">
                    <option value="">Any skill</option>
                    @foreach ($skills as $option)
                        <option value="{{ $option }}" @selected($skill === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </x-period-picker>

    <div class="sheet overflow-x-auto">
        @if ($rows->isEmpty())
            <p class="p-6 text-ink-soft">
                @if ($skill)
                    No technician has the skill {{ $skill }}. <a href="{{ route('technicians.index', $keep(['skill' => null])) }}" class="link">Show everyone</a>
                @else
                    No technicians are set up. Add them under Staff, with the role Technician.
                @endif
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Technician</th>
                        <th>Today</th>
                        <th class="amount">Hours at work</th>
                        <th class="amount">Hours on jobs</th>
                        <th class="amount">Hours billed</th>
                        <th class="amount">Jobs handed back</th>
                        <th class="amount">Comebacks</th>
                        @if ($showMoney)
                            <th class="amount">Labour invoiced</th>
                            <th class="amount">Commission</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $day = $today->get($row['user']->id);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('technicians.show', $row['user']) }}" class="link">{{ $row['user']->name }}</a>
                                @if (filled($row['user']->skills))
                                    <span class="block max-w-xs text-sm text-ink-soft">{{ implode(', ', $row['user']->skills) }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if (! $day)
                                    <span class="text-ink-soft">Not clocked in</span>
                                @elseif ($day->status->isAway())
                                    <span class="rounded bg-hivis px-1.5 font-medium">{{ $day->status->label() }}</span>
                                @elseif ($day->isClockedIn())
                                    In since {{ $day->clocked_in_at->format('H:i') }}
                                @else
                                    <span class="text-ink-soft">{{ $day->clocked_out_at ? 'Left at '.$day->clocked_out_at->format('H:i') : 'At work' }}</span>
                                @endif
                            </td>
                            <td class="amount">
                                {{ $hours($row['attended']) }}
                                @if ($row['daysAway'] > 0)
                                    <span class="block text-sm text-ink-soft">{{ $row['daysAway'] }} {{ Str::plural('day', $row['daysAway']) }} away</span>
                                @endif
                            </td>
                            <td class="amount">
                                {{ $hours($row['worked']) }}
                                @if ($row['utilisation'] !== null)
                                    <span class="block text-sm text-ink-soft">{{ $row['utilisation'] }}% of time at work</span>
                                @endif
                            </td>
                            <td class="amount">
                                {{ $row['billed'] > 0 ? Capacity::hours($row['billed']) : '' }}
                                @if ($row['efficiency'] !== null)
                                    <span class="block text-sm text-ink-soft">{{ $row['efficiency'] }}% of time on jobs</span>
                                @endif
                            </td>
                            <td class="amount">{{ $row['delivered'] ?: '' }}</td>
                            <td class="amount">
                                @if ($row['comebacks'] > 0)
                                    <span class="rounded bg-hivis px-1.5 font-medium">{{ $row['comebacks'] }}</span>
                                @endif
                            </td>
                            @if ($showMoney)
                                <td class="amount">@money($row['labour'])</td>
                                <td class="amount">
                                    @if ($row['user']->commission_rate > 0)
                                        @money($row['commission'])
                                        <span class="block text-sm text-ink-soft">at {{ $row['user']->commission_rate + 0 }}%</span>
                                    @else
                                        <span class="text-ink-soft">None set</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                @if ($showMoney && $rows->count() > 1)
                    <tfoot>
                        <tr>
                            <td colspan="7" class="font-medium">Total</td>
                            <td class="amount font-medium">@money($rows->sum('labour'))</td>
                            <td class="amount font-medium">@money($rows->sum('commission'))</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        @endif
    </div>

    <div class="mt-4 max-w-[80ch] space-y-1.5 text-sm text-ink-soft">
        <p>Hours at work are from clocking in and out; hours on jobs are from the job clocks; hours billed are the labour hours invoiced. A comeback is a warranty return, counted against whoever did the original work.</p>
        @if ($showMoney)
            <p>Commission is on labour invoiced, paid or not. Only the owner sees the last two columns.</p>
        @endif
    </div>
</x-layout.app>
