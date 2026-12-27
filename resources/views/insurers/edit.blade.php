<x-layout.app :title="'Edit '.$insurer->name">
    <x-slot:back>
        <a href="{{ route('insurers.show', $insurer) }}" class="link">Back to {{ $insurer->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('insurers.update', $insurer) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('insurers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('insurers.show', $insurer) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
