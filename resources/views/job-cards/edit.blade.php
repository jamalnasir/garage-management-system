<x-layout.app :title="'Edit '.$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('job-cards.update', $jobCard) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('job-cards._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('job-cards.show', $jobCard) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
