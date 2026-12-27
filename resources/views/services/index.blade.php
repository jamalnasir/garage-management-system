<x-layout.app title="Services">
    <x-slot:actions>
        @if ($starterListMissing > 0)
            <form method="POST" action="{{ route('services.starter-list') }}">
                @csrf
                <button class="btn btn-plain">Load the starter list</button>
            </form>
        @endif
        <a href="{{ route('services.create') }}" class="btn btn-primary">Add a service</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        The garage's price list. Adding a service to an estimate fills in the labour charge and the parts it normally uses.
        @if ($starterListMissing > 0)
            The starter list adds {{ $starterListMissing }} common jobs, grouped by category and without prices, for you to price.
        @endif
    </p>

    @if ($groups->isEmpty())
        <div class="sheet p-6 text-ink-soft">No services yet. Add the jobs you do most often, such as an oil change or a brake pad replacement, or load the starter list.</div>
    @else
        <div class="sheet overflow-x-auto">
            <table class="list">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Parts included</th>
                        <th class="amount">Hours</th>
                        <th class="amount">Labour</th>
                        <th class="amount">With parts</th>
                    </tr>
                </thead>
                @foreach ($groups as $category => $services)
                    <tbody>
                        @if ($category !== '' || $groups->count() > 1)
                            <tr>
                                <th colspan="5" scope="colgroup" class="bg-bench/60 font-display text-base font-semibold text-ink">{{ $category !== '' ? $category : 'No category' }}</th>
                            </tr>
                        @endif
                        @foreach ($services as $service)
                            <tr @class(['text-ink-soft' => ! $service->is_active])>
                                <td>
                                    <a href="{{ route('services.edit', $service) }}" class="link">{{ $service->name }}</a>
                                    @if ($service->needsPrice())
                                        <span class="block text-sm">Not on estimates yet. Set a price to offer it.</span>
                                    @elseif (! $service->is_active)
                                        <span class="block text-sm">No longer offered</span>
                                    @endif
                                </td>
                                <td class="text-[0.9375rem]">
                                    @forelse ($service->parts as $part)
                                        {{ $part->pivot->quantity + 0 }} × {{ $part->name }}@if (! $loop->last)<br>@endif
                                    @empty
                                        <span class="text-ink-soft">Labour only</span>
                                    @endforelse
                                </td>
                                <td class="amount">{{ $service->hours > 0 ? $service->hours + 0 : '' }}</td>
                                <td class="amount">{{ $service->needsPrice() ? '' : App\Support\Money::format($service->price) }}</td>
                                <td class="amount">{{ $service->needsPrice() ? '' : App\Support\Money::format($service->total()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif
</x-layout.app>
