<x-layout.app title="Add a package">
    <x-slot:back>
        <a href="{{ route('packages.index') }}" class="link">Packages</a>
    </x-slot:back>

    <form method="POST" action="{{ route('packages.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('packages._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save package</button>
            <a href="{{ route('packages.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
