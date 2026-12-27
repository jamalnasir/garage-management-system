<x-layout.app :title="'Edit '.$package->name">
    <x-slot:back>
        <a href="{{ route('packages.index') }}" class="link">Packages</a>
    </x-slot:back>

    <form method="POST" action="{{ route('packages.update', $package) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('packages._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('packages.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
