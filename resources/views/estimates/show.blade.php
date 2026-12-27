<x-layout.guest title="Your estimate" :wide="true">
    <x-brand />

    <h1 class="mt-6 text-3xl leading-tight">
        Estimate for your {{ $jobCard->vehicle->make }} {{ $jobCard->vehicle->model }}
    </h1>
    <p class="mt-2">
        <x-plate :registration="$jobCard->vehicle->registration" />
        <span class="ml-2 text-ink-soft">Job card {{ $jobCard->number }}@if ($revision && $revision->number > 1), revision {{ $revision->number }}@endif</span>
    </p>
    @if ($revision && ! $revision->isExpired())
        <p class="mt-2 text-ink-soft">These prices hold until {{ $revision->valid_until->format('j F Y') }}.</p>
    @endif

    @if (session('status'))
        <p class="mt-6 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5" role="status">{{ session('status') }}</p>
    @endif

    @if (filled($jobCard->estimate_summary))
        <section class="mt-8">
            <h2 class="text-xl">In plain words</h2>
            <p class="mt-1 max-w-[65ch] whitespace-pre-line">{{ $jobCard->estimate_summary }}</p>
        </section>
    @endif

    @if ($jobCard->inspection?->isComplete())
        @php
            $tally = $jobCard->inspection->tally();
            $findings = $jobCard->inspection->findings();
        @endphp

        <section class="mt-8">
            <h2 class="text-xl">What we found</h2>
            <p class="mt-1 text-ink-soft">
                We checked {{ $jobCard->inspection->items->count() }} points on your vehicle.
                @if ($findings->isEmpty())
                    Everything is in good order.
                @else
                    {{ $tally['good'] }} are fine. These need your attention:
                @endif
            </p>

            @if ($findings->isNotEmpty())
                <ul class="sheet mt-3 divide-y divide-line">
                    @foreach ($findings as $item)
                        <li class="p-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <span class="font-medium">{{ $item->label }}</span>
                                <span class="rating rating-{{ $item->rating->value }}">{{ $item->rating->label() }}</span>
                            </div>
                            @if ($item->note)
                                <p class="mt-1 max-w-[60ch]">{{ $item->note }}</p>
                            @endif
                            @if ($item->photos->isNotEmpty())
                                <ul class="mt-3 flex flex-wrap gap-2">
                                    @foreach ($item->photos as $photo)
                                        <li><a href="{{ $photo->customerUrl() }}" target="_blank" rel="noopener"><img src="{{ $photo->customerUrl() }}" alt="{{ $item->label }}, photo {{ $loop->iteration }}" class="size-28 rounded-md border border-line object-cover" loading="lazy"></a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <h2 class="mt-8 text-xl">Your estimate</h2>
    @endif

    @php
        $pending = $jobCard->items->where('approval', App\Enums\Approval::Pending);
        $answered = $jobCard->items->where('approval', '!==', App\Enums\Approval::Pending);
    @endphp

    @if ($canAnswer && $pending->isNotEmpty())
        <p class="mt-6 max-w-[60ch]">
            Choose what you would like us to do. We only start work you approve, and you can
            call us if anything is unclear.
        </p>

        <form method="POST" action="{{ url()->full() }}" class="sheet mt-4">
            @csrf

            <ul class="divide-y divide-line">
                @foreach ($pending as $item)
                    <li class="p-4">
                        <fieldset>
                            <legend class="flex w-full items-baseline justify-between gap-4">
                                <span class="font-medium">{{ $item->description }}</span>
                                <span class="amount">@money($item->total)</span>
                            </legend>
                            <p class="text-sm text-ink-soft">
                                {{ $item->kind->label() }}@if ($item->quantity != 1), {{ $item->quantity + 0 }} at @money($item->unit_price) each @endif
                            </p>
                            <div class="mt-3 flex gap-5">
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="decisions[{{ $item->id }}]" value="approved" class="size-4 accent-petrol" required>
                                    Go ahead
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="decisions[{{ $item->id }}]" value="declined" class="size-4 accent-petrol">
                                    Not this time
                                </label>
                            </div>
                        </fieldset>
                    </li>
                @endforeach
            </ul>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line p-4">
                <p class="text-ink-soft">Total if you approve everything: <span class="font-medium text-ink">@money($pending->sum->total)</span></p>
                <button class="btn btn-primary px-5 py-2.5 text-base">Send my answer</button>
            </div>
        </form>
    @elseif ($pending->isNotEmpty() && $revision?->isExpired() && $jobCard->status->isOpen())
        <p class="mt-6 max-w-[60ch] rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5">
            This estimate ran out on {{ $revision->valid_until->format('j F Y') }}, so it can no longer be approved here.
            Call the workshop{{ config('garage.phone') ? ' on '.config('garage.phone') : '' }} and we will send you an updated one.
        </p>
    @elseif ($pending->isNotEmpty())
        <p class="mt-6">This estimate is closed. Please call the workshop if you have a question about it.</p>
    @endif

    <x-tax-note class="mt-3" />

    @if ($canAnswer)
        <p class="mt-3 text-[0.9375rem]">
            Need it on paper for payment or approval?
            <a href="{{ $proformaUrl }}" class="link" target="_blank" rel="noopener">Download a proforma invoice (PDF)</a>
        </p>
    @endif

    @if ($answered->isNotEmpty())
        <h2 class="mt-8 text-xl">Already answered</h2>
        <ul class="sheet mt-3 divide-y divide-line">
            @foreach ($answered as $item)
                <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 p-4">
                    <span>{{ $item->description }}</span>
                    <span class="flex items-baseline gap-4">
                        <span class="approval approval-{{ $item->approval->value }}">{{ $item->approval->label() }}</span>
                        <span class="amount">@money($item->total)</span>
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-sm text-ink-soft">
            Changed your mind? Call the workshop{{ config('garage.phone') ? ' on '.config('garage.phone') : '' }} and we will update it.
        </p>
    @endif
</x-layout.guest>
