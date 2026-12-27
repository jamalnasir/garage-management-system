<x-layout.app title="Add a customer">
    <x-slot:back>
        <a href="{{ route('customers.index') }}" class="link">Customers</a>
    </x-slot:back>

    <form method="POST" action="{{ route('customers.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('customers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save customer</button>
            <a href="{{ route('customers.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
