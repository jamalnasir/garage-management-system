<x-layout.app title="Add a service">
    <x-slot:back>
        <a href="{{ route('services.index') }}" class="link">Services</a>
    </x-slot:back>

    <form method="POST" action="{{ route('services.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('services._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save service</button>
            <a href="{{ route('services.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
