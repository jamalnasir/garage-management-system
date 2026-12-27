@php
    $lines = old('lines', $ordered);
    $rows = max(4, count($lines) + 1);
@endphp

<x-layout.app title="Record a delivery">
    <x-slot:back>
        <a href="{{ route('purchases.index') }}" class="link">Deliveries</a>
    </x-slot:back>

    @if ($parts->isEmpty())
        <div class="sheet max-w-2xl p-5">
            <p>There are no parts to receive yet.</p>
            <a href="{{ route('parts.create') }}" class="btn btn-plain mt-3">Add a part first</a>
        </div>
    @else
        <form method="POST" action="{{ route('purchases.store') }}" class="sheet max-w-3xl">
            @csrf
            @if ($order)
                <input type="hidden" name="purchase_order_id" value="{{ $order->id }}">
                <p class="border-b border-line px-5 py-3 text-[0.9375rem]">
                    Receiving order <a href="{{ route('purchase-orders.show', $order) }}" class="link">{{ $order->number }}</a>.
                    Change any quantity or cost that differs from what arrived.
                </p>
            @endif

            <div class="grid gap-4 p-5 sm:grid-cols-3">
                <x-field name="supplier_id" label="Supplier">
                    <select id="supplier_id" name="supplier_id" class="input">
                        <option value="">Not recorded</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $supplierId) === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="received_on" label="Delivery date">
                    <input id="received_on" name="received_on" type="date" value="{{ old('received_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
                </x-field>

                <x-field name="reference" label="Supplier's invoice number">
                    <input id="reference" name="reference" type="text" value="{{ old('reference') }}" class="input">
                </x-field>
            </div>

            <div class="overflow-x-auto border-t border-line">
                <table class="list" data-purchase-lines>
                    <thead>
                        <tr>
                            <th>Part delivered</th>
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

                <x-field name="notes" label="Notes (optional)">
                    <textarea id="notes" name="notes" rows="2" class="input">{{ old('notes') }}</textarea>
                </x-field>

                <div class="flex gap-2 pt-1">
                    <button class="btn btn-primary">Record delivery</button>
                    <a href="{{ route('purchases.index') }}" class="btn btn-plain">Cancel</a>
                </div>
            </div>
        </form>
    @endif
</x-layout.app>
