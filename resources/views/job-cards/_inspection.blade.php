@php
    $inspection = $jobCard->inspection;
@endphp

<section class="sheet jump-target" id="inspection">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
        <h2 class="text-xl">Inspection</h2>

        @can('work', $jobCard)
            @if ($inspection)
                <a href="{{ route('job-cards.inspection.edit', $jobCard) }}" class="btn btn-plain">{{ $inspection->isComplete() ? 'Correct' : 'Continue inspection' }}</a>
            @else
                <form method="POST" action="{{ route('job-cards.inspection.store', $jobCard) }}">
                    @csrf
                    <button class="btn btn-plain">Start inspection</button>
                </form>
            @endif
        @endcan
    </div>

    @error('inspection')
        <p class="field-error px-5">{{ $message }}</p>
    @enderror

    @if (! $inspection)
        <p class="px-5 pt-2 pb-5 text-ink-soft">
            No inspection yet. Rating each point and adding photos shows the customer why work is needed.
        </p>
    @else
        @php
            $tally = $inspection->tally();
            $findings = $inspection->findings();
        @endphp

        <p class="flex flex-wrap gap-x-5 gap-y-1 px-5 pt-3">
            <span class="rating rating-critical">{{ $tally['critical'] }} critical</span>
            <span class="rating rating-attention">{{ $tally['attention'] }} need attention</span>
            <span class="rating rating-good">{{ $tally['good'] }} good</span>
            <span class="text-sm text-ink-soft">
                {{ $inspection->isComplete() ? 'Finished '.$inspection->completed_at->format('j M, H:i') : 'Not finished: '.$inspection->items->whereNull('rating')->count().' still to rate' }}
            </span>
        </p>

        @if ($findings->isEmpty())
            <p class="px-5 pt-2 pb-5 text-ink-soft">{{ $inspection->isComplete() ? 'Nothing needs attention.' : '' }}</p>
        @else
            <ul class="mt-3 divide-y divide-line border-t border-line">
                @foreach ($findings as $item)
                    <li class="px-5 py-3">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                            <span class="font-medium">{{ $item->label }}</span>
                            <span class="rating rating-{{ $item->rating->value }}">{{ $item->rating->label() }}</span>
                        </div>
                        @if ($item->note)
                            <p class="mt-0.5 max-w-[70ch] text-[0.9375rem]">{{ $item->note }}</p>
                        @endif
                        @if ($item->photos->isNotEmpty())
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($item->photos as $photo)
                                    <li><a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="{{ $item->label }}, photo {{ $loop->iteration }}" class="thumb" loading="lazy"></a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($inspection->isComplete())
            <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">
                The customer sees these findings and photos on the estimate page.
            </p>
        @endif
    @endif
</section>
