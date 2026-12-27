<x-layout.app title="Add a vehicle">
    <x-slot:back>
        <a href="{{ route('customers.show', $customer) }}" class="link">Back to {{ $customer->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('customers.vehicles.store', $customer) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('vehicles._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save vehicle</button>
            <a href="{{ route('customers.show', $customer) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
