<x-layout.app title="Edit estimate line">
    <x-slot:back>
        <a href="{{ route('job-cards.show', $jobCard) }}#estimate" class="link">Back to {{ $jobCard->number }}</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <form method="POST" action="{{ route('items.update', $item) }}" class="sheet space-y-4 p-5">
            @csrf
            @method('PUT')

            <x-field name="kind" label="Type">
                <select id="kind" name="kind" class="input max-w-xs">
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind->value }}" @selected(old('kind', $item->kind->value) === $kind->value)>{{ $kind->label() }}</option>
                    @endforeach
                </select>
            </x-field>

            @if ($parts->isNotEmpty())
                <x-field name="part_id" label="Part from stock (optional)" :hint="$item->isIssued() ? 'Already taken from stock. Changing the part or quantity puts it back first.' : null">
                    <select id="part_id" name="part_id" class="input max-w-md" data-stock-part>
                        <option value="">Not from stock</option>
                        @foreach ($parts as $part)
                            <option value="{{ $part->id }}" data-name="{{ $part->name }}" data-price="{{ App\Support\Money::toInput($part->sell_price) }}" @selected((int) old('part_id', $item->part_id) === $part->id)>
                                {{ $part->name }} ({{ $part->on_hand + 0 }} in stock)
                            </option>
                        @endforeach
                    </select>
                </x-field>
            @endif

            <x-field name="description" label="Work or part">
                <input id="description" name="description" type="text" value="{{ old('description', $item->description) }}" class="input" required>
            </x-field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="quantity" label="Quantity">
                    <input id="quantity" name="quantity" type="number" step="0.01" min="0.01" value="{{ old('quantity', $item->quantity + 0) }}" class="input" required>
                </x-field>

                <x-field name="unit_price" label="Price each">
                    <input id="unit_price" name="unit_price" type="number" step="0.01" min="0" value="{{ old('unit_price', App\Support\Money::toInput($item->unit_price)) }}" class="input" required>
                </x-field>
            </div>

            @if ($item->kind === App\Enums\ItemKind::Labour)
                <x-field name="hours" label="Labour hours sold (optional)" hint="Used in reports to compare hours billed with hours worked." class="max-w-xs">
                    <input id="hours" name="hours" type="number" step="0.01" min="0" value="{{ old('hours', $item->hours) }}" class="input">
                </x-field>
            @endif

            @if (config('garage.tax_rate') > 0)
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="taxable" value="1" class="size-4 accent-petrol" @checked(old('taxable', $item->taxable))>
                    {{ config('garage.tax_label') }} applies to this line
                </label>
            @endif

            @if ($item->approval !== App\Enums\Approval::Pending)
                <p class="text-sm text-ink-soft">
                    The customer has already answered this line. Changing the description, quantity or price asks them again.
                </p>
            @endif

            <div class="flex gap-2 pt-1">
                <button class="btn btn-primary">Save changes</button>
                <a href="{{ route('job-cards.show', $jobCard) }}#estimate" class="btn btn-plain">Cancel</a>
            </div>
        </form>

        <form method="POST" action="{{ route('items.destroy', $item) }}" class="mt-4">
            @csrf
            @method('DELETE')
            <button class="btn btn-danger" data-confirm="Remove this line from the estimate?">Remove this line</button>
        </form>
    </div>
</x-layout.app>
