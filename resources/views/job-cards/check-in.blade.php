<x-layout.app :title="'Check-in report for '.$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}#check-in" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('job-cards.check-in.update', $jobCard) }}" enctype="multipart/form-data" class="max-w-3xl space-y-5" data-check-in>
        @csrf
        @method('PUT')

        <section class="sheet space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p>
                    <x-plate :registration="$jobCard->vehicle->registration" class="text-lg" />
                    <span class="ml-2 font-medium">{{ $jobCard->vehicle->title }}</span>
                </p>
                <p class="text-sm text-ink-soft">{{ $jobCard->customer->name }}</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="odometer" label="Odometer reading">
                    <input id="odometer" name="odometer" type="number" min="0" inputmode="numeric" value="{{ old('odometer', $jobCard->odometer) }}" class="input">
                </x-field>

                <x-field name="fuel_level" label="Fuel in the tank">
                    <select id="fuel_level" name="fuel_level" class="input">
                        <option value="">Not recorded</option>
                        @foreach (App\Models\JobCard::FUEL_LEVELS as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('fuel_level', $jobCard->fuel_level) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
            </div>

            <x-field name="check_in_notes" label="Notes" hint="Valuables left in the car, warning lights already on, anything the customer mentioned.">
                <textarea id="check_in_notes" name="check_in_notes" rows="3" class="input">{{ old('check_in_notes', $jobCard->check_in_notes) }}</textarea>
            </x-field>
        </section>

        <section class="sheet p-5">
            <h2 class="text-xl">Damage already on the vehicle</h2>
            <p class="mt-1 text-sm text-ink-soft">Tap the diagram where there is a scratch, dent or chip. Tap a mark again to remove it.</p>

            <x-car-diagram :marks="old('damage_marks') ? json_decode(old('damage_marks'), true) : $jobCard->damage_marks" :editable="true" class="mt-4 cursor-crosshair" />
            <input type="hidden" name="damage_marks" value="{{ old('damage_marks', json_encode($jobCard->damage_marks ?? [])) }}" data-marks-input>
            @error('damage_marks')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </section>

        <section class="sheet p-5">
            <h2 class="text-xl">Photos</h2>

            @if ($photos->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-3">
                    @foreach ($photos as $photo)
                        <li class="text-center">
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Check-in photo {{ $loop->iteration }}" class="thumb" loading="lazy"></a>
                            <button form="remove-photo-{{ $photo->id }}" class="link cursor-pointer text-sm" data-confirm="Remove this photo? Anything on this page you have not saved will be lost.">Remove</button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <x-field name="photos" label="Add photos" hint="Up to 6 at a time. On a phone this opens the camera." class="mt-4">
                <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="input">
            </x-field>
            @error('photos.*')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </section>

        <section class="sheet p-5">
            <h2 class="text-xl">Customer's signature</h2>
            <p class="mt-1 text-sm text-ink-soft">The customer signs to confirm the condition recorded above.</p>

            @if ($signature)
                <p class="mt-3">
                    <img src="{{ $signature->url() }}" alt="Customer's signature" class="h-24 rounded-md border border-line bg-paper">
                </p>
                <p class="mt-1 text-sm text-ink-soft">Signed {{ $jobCard->customer_signed_at?->format('j M Y, H:i') }}. Sign again below to replace it.</p>
            @endif

            <div class="mt-3">
                <canvas class="h-40 w-full touch-none rounded-md border border-dashed border-ink-soft bg-paper" data-signature-pad aria-label="Signature area"></canvas>
                <input type="hidden" name="signature" data-signature-input>
                <button type="button" class="link mt-1 cursor-pointer text-sm" data-signature-clear>Clear</button>
            </div>
            @error('signature')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </section>

        <div class="flex gap-2">
            <button class="btn btn-primary">Save check-in report</button>
            <a href="{{ route('job-cards.show', $jobCard) }}#check-in" class="btn btn-plain">Cancel</a>
        </div>
    </form>

    @foreach ($photos as $photo)
        <form id="remove-photo-{{ $photo->id }}" method="POST" action="{{ route('photos.destroy', $photo) }}">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
</x-layout.app>
