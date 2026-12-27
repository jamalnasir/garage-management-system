<x-layout.app :title="'Edit '.$part->name">
    <x-slot:back>
        <a href="{{ route('parts.show', $part) }}" class="link">Back to {{ $part->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('parts.update', $part) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('parts._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('parts.show', $part) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
