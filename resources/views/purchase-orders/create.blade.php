@php
    $lines = old('lines', $suggested);
    $rows = max(4, count($lines) + 1);
@endphp

<x-layout.app title="Order parts">
    <x-slot:back>
        <a href="{{ route('purchase-orders.index') }}" class="link">Orders</a>
    </x-slot:back>

    @if ($suppliers->isEmpty() || $parts->isEmpty())
        <div class="sheet max-w-2xl p-5">
            <p>An order needs a supplier and at least one part on record.</p>
            <div class="mt-3 flex gap-2">
                <a href="{{ route('suppliers.create') }}" class="btn btn-plain">Add a supplier</a>
                <a href="{{ route('parts.create') }}" class="btn btn-plain">Add a part</a>
            </div>
        </div>
    @else
        <form method="GET" action="{{ route('purchase-orders.create') }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-2">
            <div>
                <label for="supplier" class="field-label">Supplier</label>
                <select id="supplier" name="supplier" class="input">
                    <option value="">Choose a supplier</option>
                    @foreach ($suppliers as $option)
                        <option value="{{ $option->id }}" @selected($supplier?->is($option))>{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-plain">Fill with their low-stock parts</button>
        </form>

        <form method="POST" action="{{ route('purchase-orders.store') }}" class="sheet max-w-3xl">
            @csrf
            <input type="hidden" name="supplier_id" value="{{ old('supplier_id', $supplier?->id) }}">

            <div class="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <p class="field-label">Ordering from</p>
                    <p>{{ $supplier?->name ?? 'Choose a supplier above first.' }}</p>
                    @error('supplier_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                    @if ($supplier && $suggested === [])
                        <p class="field-hint">None of this supplier's parts are low on stock. Add what you need below.</p>
                    @endif
                </div>

                <x-field name="expected_on" label="Expected by (optional)">
                    <input id="expected_on" name="expected_on" type="date" value="{{ old('expected_on') }}" min="{{ now()->toDateString() }}" class="input">
                </x-field>
            </div>

            <div class="overflow-x-auto border-t border-line">
                <table class="list" data-purchase-lines>
                    <thead>
                        <tr>
                            <th>Part</th>
                            <th class="w-28 text-right">Quantity</th>
                            <th class="w-36 text-right">Cost each</th>
                        </tr>
                    </thead>
                    <tbody>
                        @for ($i = 0; $i < $rows; $i++)
                            @include('purchases._line', ['i' => $i, 'line' => $lines[$i] ?? []])
                        @endfor
                    </tbody>
                </table>
            </div>

            <div class="space-y-4 border-t border-line p-5">
                <button type="button" class="link cursor-pointer text-sm" data-add-line>Add another row</button>

                @if ($errors->has('lines') || $errors->has('lines.*'))
                    <ul class="field-error">
                        @foreach (collect($errors->get('lines'))->merge(collect($errors->get('lines.*'))->flatten())->unique() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif

                <x-field name="notes" label="Note to the supplier (optional)">
                    <textarea id="notes" name="notes" rows="2" class="input">{{ old('notes') }}</textarea>
                </x-field>

                <div class="flex gap-2 pt-1">
                    <button class="btn btn-primary">Save order</button>
                    <a href="{{ route('purchase-orders.index') }}" class="btn btn-plain">Cancel</a>
                </div>
            </div>
        </form>
    @endif
</x-layout.app>
