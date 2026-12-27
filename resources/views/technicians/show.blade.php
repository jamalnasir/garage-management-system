@php
    use App\Models\TimeEntry;
    use App\Support\Capacity;
@endphp

<x-layout.app :title="$technician->name">
    <x-slot:back>
        <a href="{{ route('technicians.index') }}" class="link">Technicians</a>
    </x-slot:back>

    <x-slot:heading>
        {{ $technician->name }}
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">
            Timesheet for {{ $week->format('j M') }} to {{ $week->endOfWeek()->format('j M Y') }}
        </span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('technicians.show', [$technician, 'week' => $week->subWeek()->toDateString()]) }}" class="btn btn-plain no-print">Week before</a>
        @unless ($week->isSameDay(now()->startOfWeek()))
            <a href="{{ route('technicians.show', $technician) }}" class="btn btn-plain no-print">This week</a>
        @endunless
        @if ($week->addWeek()->lte(now()))
            <a href="{{ route('technicians.show', [$technician, 'week' => $week->addWeek()->toDateString()]) }}" class="btn btn-plain no-print">Week after</a>
        @endif
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
        @can('manage-staff')
            <a href="{{ route('staff.edit', $technician) }}" class="btn btn-plain no-print">Edit</a>
        @endcan
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <section class="sheet min-w-0 overflow-x-auto">
            <table class="list">
                <thead>
                    <tr>
                        <th>Day</th>
                        <th>In</th>
                        <th>Out</th>
                        <th class="amount">At work</th>
                        <th class="amount">On jobs</th>
                        <th>Jobs</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($days as $day)
                        @php
                            $attendance = $day['attendance'];
                            $onJobs = $day['entries']->sum(fn ($entry) => $entry->worked());
                        @endphp
                        <tr @class(['text-ink-soft' => ! $attendance && $day['entries']->isEmpty()])>
                            <td class="whitespace-nowrap">
                                {{ $day['date']->format('D j M') }}
                                @if ($day['date']->isToday())
                                    <span class="ml-1 text-sm text-ink-soft">today</span>
                                @endif
                            </td>
                            @if ($attendance?->status->isAway())
                                <td colspan="2">
                                    <span class="rounded bg-hivis px-1.5 font-medium text-ink">{{ $attendance->status->label() }}</span>
                                    @if ($attendance->note)
                                        <span class="ml-1 text-sm text-ink-soft">{{ $attendance->note }}</span>
                                    @endif
                                </td>
                            @else
                                <td class="tabular-nums">{{ $attendance?->clocked_in_at?->format('H:i') }}</td>
                                <td class="tabular-nums">
                                    @if ($attendance?->clocked_out_at)
                                        {{ $attendance->clocked_out_at->format('H:i') }}
                                    @elseif ($attendance?->clocked_in_at)
                                        @if ($day['date']->isToday())
                                            <span class="text-ink-soft">Still in</span>
                                        @else
                                            <a href="{{ route('attendance.index', ['date' => $day['date']->toDateString()]) }}" class="rounded bg-hivis px-1.5 font-medium text-ink hover:underline">Not clocked out</a>
                                        @endif
                                    @endif
                                </td>
                            @endif
                            <td class="amount">{{ $attendance && $attendance->minutes() > 0 ? TimeEntry::format($attendance->minutes()) : '' }}</td>
                            <td class="amount">{{ $onJobs > 0 ? TimeEntry::format($onJobs) : '' }}</td>
                            <td>
                                @foreach ($day['entries']->groupBy('job_card_id') as $entries)
                                    <span class="block whitespace-nowrap">
                                        <a href="{{ route('job-cards.show', $entries->first()->jobCard) }}" class="link">{{ $entries->first()->jobCard->number }}</a>
                                        <span class="text-sm text-ink-soft">{{ $entries->first()->jobCard->vehicle->registration }}, {{ TimeEntry::format($entries->sum(fn ($entry) => $entry->worked())) }}</span>
                                    </span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="font-medium">Week</td>
                        <td class="amount font-medium">{{ TimeEntry::format($totals['attended']) }}</td>
                        <td class="amount font-medium">{{ TimeEntry::format($totals['worked']) }}</td>
                        <td class="text-sm text-ink-soft">
                            @if ($totals['attended'] > 0)
                                {{ round($totals['worked'] / $totals['attended'] * 100) }}% of time at work was on jobs
                            @endif
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <aside class="space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">Skills</h2>
                @if (filled($technician->skills))
                    <ul class="mt-3 flex flex-wrap gap-1.5 text-[0.9375rem]">
                        @foreach ($technician->skills as $skill)
                            <li class="rounded bg-bench px-2 py-0.5">{{ $skill }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-ink-soft">
                        None recorded.
                        @can('manage-staff')
                            <a href="{{ route('staff.edit', $technician) }}" class="link">Add them</a>
                        @endcan
                    </p>
                @endif
            </section>

            <section class="sheet p-5">
                <h2 class="text-xl">This month</h2>
                <dl class="mt-3 space-y-1.5 text-[0.9375rem]">
                    <div class="flex justify-between gap-3">
                        <dt>Hours at work</dt>
                        <dd class="font-medium tabular-nums">{{ Capacity::hours($month['attended'] / 60) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Hours on jobs</dt>
                        <dd class="font-medium tabular-nums">{{ Capacity::hours($month['worked'] / 60) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Hours billed</dt>
                        <dd class="font-medium tabular-nums">{{ Capacity::hours($month['billed']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Jobs handed back</dt>
                        <dd class="font-medium tabular-nums">{{ $month['delivered'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Comebacks</dt>
                        <dd class="font-medium tabular-nums">{{ $month['comebacks'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Days away</dt>
                        <dd class="font-medium tabular-nums">{{ $month['daysAway'] }}</dd>
                    </div>
                    @if ($showMoney)
                        <div class="flex justify-between gap-3 border-t border-line pt-2">
                            <dt>Labour invoiced</dt>
                            <dd class="font-medium tabular-nums">@money($month['labour'])</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt>Commission{{ $technician->commission_rate > 0 ? ' at '.($technician->commission_rate + 0).'%' : '' }}</dt>
                            <dd class="font-medium tabular-nums">
                                @if ($technician->commission_rate > 0)
                                    @money($month['commission'])
                                @else
                                    <span class="font-normal text-ink-soft">None set</span>
                                @endif
                            </dd>
                        </div>
                    @endif
                </dl>
            </section>

            <section class="sheet no-print">
                <h2 class="px-5 pt-5 text-xl">On the bench now</h2>
                @if ($openJobs->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">No open jobs are assigned.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line text-[0.9375rem]">
                        @foreach ($openJobs as $job)
                            <li class="px-5 py-2.5">
                                <x-plate :registration="$job->vehicle->registration" />
                                <a href="{{ route('job-cards.show', $job) }}" class="link ml-1">{{ $job->number }}</a>
                                <span class="block text-sm text-ink-soft">{{ $job->status->label() }}@if ($job->promised_at), promised {{ $job->promised_at->format('D j M, H:i') }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</x-layout.app>
