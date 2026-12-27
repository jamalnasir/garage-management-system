<x-layout.app :title="'Inspection for '.$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}#inspection" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('job-cards.inspection.update', $jobCard) }}" enctype="multipart/form-data" class="max-w-3xl">
        @csrf
        @method('PUT')

        <p class="mb-4">
            <x-plate :registration="$jobCard->vehicle->registration" class="text-lg" />
            <span class="ml-2 font-medium">{{ $jobCard->vehicle->title }}</span>
        </p>

        @error('inspection')
            <p class="mb-4 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
        @enderror

        <ol class="sheet divide-y divide-line">
            @foreach ($inspection->items as $item)
                <li class="p-4">
                    <fieldset>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <legend class="font-medium">{{ $item->label }}</legend>

                            <div class="choice">
                                @foreach ($ratings as $rating)
                                    <label class="rating-{{ $rating->value }}">
                                        <input type="radio" name="items[{{ $item->id }}][rating]" value="{{ $rating->value }}"
                                               @checked(old("items.{$item->id}.rating", $item->rating?->value) === $rating->value)>
                                        {{ $rating->short() }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem]">
                            <div>
                                <label for="note-{{ $item->id }}" class="sr-only">Note for {{ $item->label }}</label>
                                <input id="note-{{ $item->id }}" name="items[{{ $item->id }}][note]" type="text" value="{{ old("items.{$item->id}.note", $item->note) }}" class="input" placeholder="What you found, in words the customer will understand">
                            </div>
                            <div>
                                <label for="photos-{{ $item->id }}" class="sr-only">Photos for {{ $item->label }}</label>
                                <input id="photos-{{ $item->id }}" name="items[{{ $item->id }}][photos][]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="input text-sm">
                            </div>
                        </div>

                        @error("items.{$item->id}.photos.*")
                            <p class="field-error">{{ $message }}</p>
                        @enderror

                        @if ($item->photos->isNotEmpty())
                            <ul class="mt-3 flex flex-wrap gap-3">
                                @foreach ($item->photos as $photo)
                                    <li class="text-center">
                                        <a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="{{ $item->label }}, photo {{ $loop->iteration }}" class="thumb" loading="lazy"></a>
                                        <button form="remove-photo-{{ $photo->id }}" class="link cursor-pointer text-sm" data-confirm="Remove this photo? Anything on this page you have not saved will be lost.">Remove</button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </fieldset>
                </li>
            @endforeach
        </ol>

        <div class="mt-5 flex flex-wrap gap-2">
            <button name="finish" value="1" class="btn btn-primary">Finish inspection</button>
            <button class="btn btn-plain">Save and continue later</button>
        </div>

        @if ($inspection->isComplete())
            <p class="mt-3 text-sm text-ink-soft">Finished {{ $inspection->completed_at->format('j M Y, H:i') }}. You can still correct it.</p>
        @endif
    </form>

    @foreach ($inspection->items->flatMap->photos as $photo)
        <form id="remove-photo-{{ $photo->id }}" method="POST" action="{{ route('photos.destroy', $photo) }}">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
</x-layout.app>
