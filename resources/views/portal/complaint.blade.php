<x-layout.portal title="Tell us what went wrong" :back="true">
    <p class="max-w-[60ch] text-ink-soft">We would rather hear it from you. Your message goes straight to the garage, and someone will get back to you.</p>

    <form method="POST" action="{{ route('portal.complaints.store') }}" class="sheet mt-5 space-y-4 p-5">
        @csrf

        @if ($jobs->isNotEmpty())
            <x-field name="job_card_id" label="Which visit is it about? (optional)">
                <select id="job_card_id" name="job_card_id" class="input">
                    <option value="">Not about one visit</option>
                    @foreach ($jobs as $job)
                        <option value="{{ $job->id }}" @selected((int) old('job_card_id') === $job->id)>{{ $job->created_at->format('j M Y') }}, {{ $job->vehicle->registration }}, job {{ $job->number }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif

        <x-field name="details" label="What happened?">
            <textarea id="details" name="details" rows="6" class="input" required>{{ old('details') }}</textarea>
        </x-field>

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Send to the garage</button>
            <a href="{{ route('portal.home') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.portal>
