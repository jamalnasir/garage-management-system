<x-layout.app title="Add equipment">
    <x-slot:back>
        <a href="{{ route('equipment.index') }}" class="link">Equipment</a>
    </x-slot:back>

    <form method="POST" action="{{ route('equipment.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('equipment._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save equipment</button>
            <a href="{{ route('equipment.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
