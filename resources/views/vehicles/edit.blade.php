<x-layout.app :title="'Edit '.$vehicle->registration">
    <x-slot:back>
        <a href="{{ route('vehicles.show', $vehicle) }}" class="link">Back to {{ $vehicle->registration }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('vehicles._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('vehicles.show', $vehicle) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
