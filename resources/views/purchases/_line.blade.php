<tr data-line>
    <td>
        <label class="sr-only" for="line-{{ $i }}-part">Part</label>
        <select id="line-{{ $i }}-part" name="lines[{{ $i }}][part_id]" class="input" data-part>
            <option value="">Choose a part</option>
            @foreach ($parts as $part)
                <option value="{{ $part->id }}" data-cost="{{ App\Support\Money::toInput($part->cost_price) }}" @selected((int) ($line['part_id'] ?? 0) === $part->id)>
                    {{ $part->name }}{{ $part->sku ? ' ('.$part->sku.')' : '' }}
                </option>
            @endforeach
        </select>
    </td>
    <td>
        <label class="sr-only" for="line-{{ $i }}-quantity">Quantity</label>
        <input id="line-{{ $i }}-quantity" name="lines[{{ $i }}][quantity]" type="number" step="0.01" min="0.01" value="{{ $line['quantity'] ?? '' }}" class="input text-right">
    </td>
    <td>
        <label class="sr-only" for="line-{{ $i }}-cost">Cost each</label>
        <input id="line-{{ $i }}-cost" name="lines[{{ $i }}][unit_cost]" type="number" step="0.01" min="0" value="{{ $line['unit_cost'] ?? '' }}" class="input text-right" data-cost>
    </td>
</tr>
