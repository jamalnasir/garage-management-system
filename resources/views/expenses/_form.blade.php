<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="spent_on" label="Date">
        <input id="spent_on" name="spent_on" type="date" value="{{ old('spent_on', $expense->spent_on?->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
    </x-field>

    <x-field name="category" label="Category">
        <select id="category" name="category" class="input" required>
            <option value="">Choose a category</option>
            @foreach ($categories as $category)
                <option value="{{ $category->value }}" @selected(old('category', $expense->category?->value) === $category->value)>{{ $category->label() }}</option>
            @endforeach
        </select>
    </x-field>
</div>

<x-field name="description" label="What was it for?">
    <input id="description" name="description" type="text" value="{{ old('description', $expense->description) }}" class="input" placeholder="Workshop rent for March" required>
</x-field>

<x-field name="paid_to" label="Who was paid (optional)">
    <input id="paid_to" name="paid_to" type="text" value="{{ old('paid_to', $expense->paid_to) }}" class="input">
</x-field>

<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="amount" label="Amount paid">
        <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', App\Support\Money::toInput($expense->amount)) }}" class="input" required>
    </x-field>

    <x-field name="tax" :label="config('garage.tax_label').' included (optional)'" hint="Only if the garage can claim it back.">
        <input id="tax" name="tax" type="number" step="0.01" min="0" value="{{ old('tax', $expense->tax ? App\Support\Money::toInput($expense->tax) : '') }}" class="input">
    </x-field>

    <x-field name="method" label="Paid by">
        <select id="method" name="method" class="input">
            @foreach ($methods as $method)
                <option value="{{ $method->value }}" @selected(old('method', $expense->method?->value) === $method->value)>{{ $method->label() }}</option>
            @endforeach
        </select>
    </x-field>
</div>

<x-field name="receipt" label="Receipt (optional)" hint="A photo or PDF, up to 8 MB.">
    @if ($expense->receipt_path)
        <p class="mb-2 text-sm"><a href="{{ route('expenses.receipt', $expense) }}" class="link" target="_blank" rel="noopener">Open the receipt on file</a>. Choose a file below to replace it.</p>
    @endif
    <input id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="input">
</x-field>
