<x-layout.app title="Add a staff member">
    <x-slot:back>
        <a href="{{ route('staff.index') }}" class="link">Staff</a>
    </x-slot:back>

    <form method="POST" action="{{ route('staff.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('staff._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Add staff member</button>
            <a href="{{ route('staff.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
