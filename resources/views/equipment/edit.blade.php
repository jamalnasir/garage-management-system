<x-layout.app :title="'Edit '.$equipment->name">
    <x-slot:back>
        <a href="{{ route('equipment.show', $equipment) }}" class="link">{{ $equipment->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('equipment.update', $equipment) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('equipment._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('equipment.show', $equipment) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
