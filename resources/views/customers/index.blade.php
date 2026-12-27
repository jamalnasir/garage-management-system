<x-layout.app title="Customers">
    <x-slot:actions>
        <a href="{{ route('customers.create') }}" class="btn btn-primary">Add a customer</a>
    </x-slot:actions>

    <form method="GET" class="mb-4 flex gap-2">
        <label for="q" class="sr-only">Search customers</label>
        <input id="q" name="q" type="search" value="{{ request('q') }}" class="input max-w-xs" placeholder="Name, phone or registration">
        <button class="btn btn-plain">Search</button>
    </form>

    <div class="sheet overflow-x-auto">
        @if ($customers->isEmpty())
            <p class="p-6 text-ink-soft">
                @if (request()->filled('q'))
                    No customer matches “{{ request('q') }}”.
                @else
                    No customers yet. Add the first one when their vehicle arrives.
                @endif
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Vehicles</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($customers as $customer)
                        <tr>
                            <td><a href="{{ route('customers.show', $customer) }}" class="link">{{ $customer->name }}</a>@if ($customer->is_fleet) <span class="ml-1 rounded bg-bench px-1.5 text-sm">Fleet</span>@endif</td>
                            <td>{{ $customer->phone }}</td>
                            <td>{{ $customer->vehicles_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $customers->links() }}</div>
</x-layout.app>
