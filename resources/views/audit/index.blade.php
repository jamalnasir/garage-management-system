@php
    use App\Support\Money;

    // Amounts are stored in the currency's smallest unit; show them as money.
    $money = ['amount', 'total', 'price', 'sell_price', 'cost_price', 'credit_limit', 'tax', 'discount', 'subtotal', 'excess_deducted'];
    $show = function (string $attribute, mixed $value) use ($money) {
        if ($value === null || $value === '') {
            return 'empty';
        }

        if (in_array($attribute, $money, true) && is_numeric($value)) {
            return Money::format((int) $value);
        }

        return is_bool($value) ? ($value ? 'yes' : 'no') : Str::limit((string) $value, 60);
    };
@endphp

<x-layout.app title="Audit log">
    <p class="mb-4 max-w-[70ch] text-ink-soft">Who added, changed or removed money records, prices, customers, staff and settings.</p>

    <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
        <div>
            <label for="user" class="field-label">Who</label>
            <select id="user" name="user" class="input py-1.5">
                <option value="">Anyone</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected($userId === $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="type" class="field-label">What</label>
            <select id="type" name="type" class="input py-1.5">
                <option value="">Everything</option>
                @foreach ($types as $option)
                    <option value="{{ $option }}" @selected($type === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0 flex-1 sm:max-w-xs">
            <label for="q" class="field-label">Containing</label>
            <input id="q" name="q" type="search" value="{{ $term }}" class="input py-1.5" placeholder="INV-00012">
        </div>
        <button class="btn btn-plain">Show</button>
    </form>

    <div class="sheet overflow-x-auto">
        @if ($entries->isEmpty())
            <p class="p-6 text-ink-soft">Nothing has been recorded{{ $type || $userId || $term ? ' for that choice' : ' yet' }}.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>What</th>
                        <th>Change</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="whitespace-nowrap">{{ $entry->created_at->format('j M Y, H:i') }}</td>
                            <td class="whitespace-nowrap">{{ $entry->user_name ?? 'The system' }}</td>
                            <td>
                                <span @class(['rounded bg-hivis px-1.5 font-medium' => $entry->action === App\Models\AuditLog::DELETED])>{{ ucfirst($entry->verb()) }}</span>
                                {{ $entry->label }}
                            </td>
                            <td class="text-[0.9375rem]">
                                @foreach ($entry->changes ?? [] as $attribute => [$before, $after])
                                    <span class="block">
                                        <span class="text-ink-soft">{{ Str::of($attribute)->replace('_', ' ')->ucfirst() }}:</span>
                                        {{ $show($attribute, $before) }} to {{ $show($attribute, $after) }}
                                    </span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $entries->links() }}</div>
</x-layout.app>
