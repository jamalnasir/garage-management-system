<x-layout.app :title="'Quality check for '.$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('job-cards.quality.update', $jobCard) }}" class="max-w-2xl">
        @csrf
        @method('PUT')

        <p class="mb-4">
            <x-plate :registration="$jobCard->vehicle->registration" class="text-lg" />
            <span class="ml-2 font-medium">{{ $jobCard->vehicle->title }}</span>
        </p>

        @error('results')
            <p class="mb-4 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
        @enderror

        @if ($points === [])
            <p class="sheet p-5">The quality checklist is empty, so there is nothing to tick off. Saving marks the job as checked.</p>
        @else
            <ol class="sheet divide-y divide-line">
                @foreach ($points as $i => $point)
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                        <span id="point-{{ $i }}">{{ $point }}</span>

                        <div class="choice" role="radiogroup" aria-labelledby="point-{{ $i }}">
                            @foreach (['ok' => ['OK', 'rating-good'], 'problem' => ['Problem', 'rating-critical'], 'na' => ['Does not apply', '']] as $value => [$label, $tone])
                                <label class="{{ $tone }}">
                                    <input type="radio" name="results[{{ $i }}]" value="{{ $value }}" @checked(old("results.{$i}", $previous[$point] ?? null) === $value) required>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        <x-field name="notes" label="Notes (optional)" hint="If anything is a problem, say what needs putting right." class="mt-4">
            <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $jobCard->qualityCheck?->notes) }}</textarea>
        </x-field>

        <p class="mt-4 text-sm text-ink-soft">
            If every point is OK the job moves to Ready for pickup. If any point is a problem it goes back to In progress.
        </p>

        <div class="mt-4 flex gap-2">
            <button class="btn btn-primary">Record quality check</button>
            <a href="{{ route('job-cards.show', $jobCard) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
