@php
    $checkInPhotos = $jobCard->photos->where('kind', App\Models\Photo::CHECK_IN);
    $signature = $jobCard->photos->firstWhere('kind', App\Models\Photo::SIGNATURE);
@endphp

<section class="sheet jump-target p-5" id="check-in">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl">Check-in report</h2>
        @can('manage-records')
            <a href="{{ route('job-cards.check-in.edit', $jobCard) }}" class="btn btn-plain">{{ $jobCard->hasCheckInReport() || $checkInPhotos->isNotEmpty() ? 'Edit' : 'Record condition' }}</a>
        @endcan
    </div>

    @if (! $jobCard->hasCheckInReport() && $checkInPhotos->isEmpty())
        <p class="mt-2 text-ink-soft">
            The vehicle's condition on arrival has not been recorded. Photos, damage marks and a signature settle any later dispute about a scratch.
        </p>
    @else
        <div class="mt-4 grid gap-6 sm:grid-cols-[11rem_minmax(0,1fr)]">
            <x-car-diagram :marks="$jobCard->damage_marks" class="!w-36" />

            <div>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-3">
                    <div>
                        <dt class="text-sm text-ink-soft">Fuel</dt>
                        <dd>{{ $jobCard->fuel_level !== null ? App\Models\JobCard::FUEL_LEVELS[$jobCard->fuel_level] : 'Not recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Damage marks</dt>
                        <dd>{{ count($jobCard->damage_marks ?? []) ?: 'None' }}</dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-sm text-ink-soft">Customer's signature</dt>
                        <dd>
                            @if ($signature)
                                <img src="{{ $signature->url() }}" alt="Customer's signature" class="mt-1 h-14 rounded border border-line bg-paper">
                                <span class="text-sm text-ink-soft">{{ $jobCard->customer_signed_at?->format('j M Y, H:i') }}</span>
                            @else
                                Not signed
                            @endif
                        </dd>
                    </div>
                    @if ($jobCard->check_in_notes)
                        <div class="col-span-2">
                            <dt class="text-sm text-ink-soft">Notes</dt>
                            <dd class="whitespace-pre-line">{{ $jobCard->check_in_notes }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($checkInPhotos->isNotEmpty())
                    <ul class="mt-4 flex flex-wrap gap-2">
                        @foreach ($checkInPhotos as $photo)
                            <li><a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Check-in photo {{ $loop->iteration }}" class="thumb" loading="lazy"></a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif
</section>
