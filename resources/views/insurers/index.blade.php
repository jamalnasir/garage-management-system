<x-layout.app title="Insurers">
    <x-slot:actions>
        <a href="{{ route('insurers.create') }}" class="btn btn-primary">Add an insurer</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        Insurance companies the garage does claim work for. Choose one on a job card and the work is invoiced to them, less the owner's excess.
    </p>

    @if ($insurers->isEmpty())
        <div class="sheet max-w-2xl p-5">
            <h2 class="text-xl">No insurers yet</h2>
            <p class="mt-2">Add the insurance companies you deal with. Each one needs a name, a claims contact and how many days they take to pay.</p>
            <a href="{{ route('insurers.create') }}" class="btn btn-primary mt-4">Add the first insurer</a>
        </div>
    @else
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($insurers as $insurer)
                @php
                    $balance = $owed[$insurer->id] ?? 0;
                    $late = $overdue[$insurer->id] ?? 0;
                    $claims = $open[$insurer->id] ?? 0;
                @endphp
                <li>
                    <a href="{{ route('insurers.show', $insurer) }}" class="sheet block p-5 hover:border-ink-soft">
                        <h2 class="text-xl">{{ $insurer->name }}</h2>
                        <p class="text-sm text-ink-soft">{{ $insurer->phone }}@if ($insurer->email), {{ $insurer->email }}@endif</p>

                        <dl class="mt-4 grid grid-cols-2 gap-x-4 border-t border-line pt-3 text-[0.9375rem]">
                            <div>
                                <dt class="text-sm text-ink-soft">Claims in the workshop</dt>
                                <dd class="font-display text-2xl font-semibold tabular-nums">{{ $claims }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-ink-soft">Owes the garage</dt>
                                <dd class="font-display text-2xl font-semibold tabular-nums">@money($balance)</dd>
                                @if ($late > 0)
                                    <dd><span class="rounded bg-hivis px-1.5 text-sm font-medium">@money($late) overdue</span></dd>
                                @endif
                            </div>
                        </dl>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layout.app>
