<x-layout.app title="Add a supplier">
    <x-slot:back>
        <a href="{{ route('suppliers.index') }}" class="link">Suppliers</a>
    </x-slot:back>

    <form method="POST" action="{{ route('suppliers.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('suppliers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save supplier</button>
            <a href="{{ route('suppliers.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
