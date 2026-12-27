<x-layout.app title="Suppliers">
    <x-slot:actions>
        <a href="{{ route('suppliers.create') }}" class="btn btn-primary">Add a supplier</a>
    </x-slot:actions>

    <div class="sheet overflow-x-auto">
        @if ($suppliers->isEmpty())
            <p class="p-6 text-ink-soft">No suppliers yet. Add the shops and dealers you buy parts from.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Email</th>
                        <th class="amount">Parts supplied</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td><a href="{{ route('suppliers.show', $supplier) }}" class="link">{{ $supplier->name }}</a></td>
                            <td>{{ $supplier->phone }}</td>
                            <td>{{ $supplier->email }}</td>
                            <td class="amount">{{ $supplier->parts_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layout.app>
