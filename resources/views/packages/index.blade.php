<x-layout.app title="Packages">
    <x-slot:actions>
        <a href="{{ route('packages.create') }}" class="btn btn-primary">Add a package</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        Services sold together for one labour price. Parts are charged on top at their usual prices.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($packages->isEmpty())
            <p class="p-6 text-ink-soft">No packages yet. Put two or more services from the price list together and give them one price.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Package</th>
                        <th>Services included</th>
                        <th class="amount">Labour one by one</th>
                        <th class="amount">Package labour</th>
                        <th class="amount">With parts</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($packages as $package)
                        <tr @class(['text-ink-soft' => ! $package->is_active])>
                            <td>
                                <a href="{{ route('packages.edit', $package) }}" class="link">{{ $package->name }}</a>
                                @if ($package->description)
                                    <span class="block max-w-xs text-sm text-ink-soft">{{ $package->description }}</span>
                                @endif
                                @unless ($package->is_active)
                                    <span class="block text-sm">No longer offered</span>
                                @endunless
                            </td>
                            <td class="text-[0.9375rem]">
                                @foreach ($package->services as $service)
                                    {{ $service->name }}@if (! $loop->last)<br>@endif
                                @endforeach
                            </td>
                            <td class="amount">@money($package->usualPrice())</td>
                            <td class="amount">
                                @money($package->price)
                                @if ($package->discount() > 0)
                                    <span class="block text-sm text-ink-soft">saves @money($package->discount())</span>
                                @endif
                            </td>
                            <td class="amount">@money($package->price + $package->partsPrice())</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layout.app>
