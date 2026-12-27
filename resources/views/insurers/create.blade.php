<x-layout.app title="Add an insurer">
    <x-slot:back>
        <a href="{{ route('insurers.index') }}" class="link">Insurers</a>
    </x-slot:back>

    <form method="POST" action="{{ route('insurers.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('insurers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save insurer</button>
            <a href="{{ route('insurers.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
