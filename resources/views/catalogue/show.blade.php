<x-layout.app :title="$make->name">
    <x-slot:back>
        <a href="{{ route('catalogue.index') }}" class="link">Vehicle list</a>
    </x-slot:back>

    <x-slot:actions>
        <form method="POST" action="{{ route('catalogue.makes.destroy', $make) }}">
            @csrf
            @method('DELETE')
            <button class="btn btn-danger" data-confirm="Remove this make and its models?">Remove this make</button>
        </form>
    </x-slot:actions>

    <form method="POST" action="{{ route('catalogue.models.store', $make) }}" class="sheet mb-5 flex max-w-3xl flex-wrap items-end gap-3 p-5">
        @csrf
        <div class="min-w-0 flex-1">
            <label for="name" class="field-label">Add a model</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Model name" required>
        </div>
        <div>
            <label for="vehicle_type" class="field-label">Type</label>
            <select id="vehicle_type" name="vehicle_type" class="input">
                <option value="">Not sure</option>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected(old('vehicle_type') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-primary">Add model</button>
        @error('name')
            <p class="field-error w-full">{{ $message }}</p>
        @enderror
    </form>

    @if ($groups->isEmpty())
        <p class="sheet max-w-3xl p-6 text-ink-soft">No models listed for {{ $make->name }} yet.</p>
    @endif

    <div class="max-w-3xl space-y-5">
        @foreach ($groups->sortKeys() as $type => $models)
            <section class="sheet">
                <h2 class="px-5 pt-5 text-xl">
                    {{ $type !== '' ? App\Enums\VehicleType::from($type)->plural() : 'Type not recorded' }}
                    <span class="ml-1 font-sans text-base font-normal text-ink-soft">{{ $models->count() }}</span>
                </h2>

                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($models as $model)
                        <li id="model-{{ $model->id }}" class="jump-target">
                            <details class="group" @if ($errors->{"version{$model->id}"}->any()) open @endif>
                                <summary class="flex cursor-pointer list-none flex-wrap items-baseline justify-between gap-x-4 px-5 py-3 hover:bg-bench/60">
                                    <span class="font-medium">{{ $model->name }}</span>
                                    <span class="text-sm text-ink-soft">
                                        {{ $model->versions->isEmpty() ? 'No versions listed' : $model->versions->count().' '.Str::plural('version', $model->versions->count()) }}
                                        <span class="link ml-2 group-open:hidden">Open</span><span class="link ml-2 hidden group-open:inline">Close</span>
                                    </span>
                                </summary>

                                <div class="space-y-4 bg-bench/40 px-5 py-4">
                                    @if ($model->versions->isNotEmpty())
                                        <ul class="space-y-1.5 text-[0.9375rem]">
                                            @foreach ($model->versions as $version)
                                                <li class="flex flex-wrap items-baseline justify-between gap-x-4">
                                                    <span>
                                                        {{ $version->name }}
                                                        <span class="text-ink-soft">{{ collect([$version->fuel_type?->label(), $version->years()])->filter()->implode(', ') }}</span>
                                                    </span>
                                                    <form method="POST" action="{{ route('catalogue.versions.destroy', $version) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="link cursor-pointer text-sm" data-confirm="Remove this version?">Remove</button>
                                                    </form>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <form method="POST" action="{{ route('catalogue.versions.store', $model) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_6rem_6rem_9rem_auto] sm:items-end">
                                        @csrf
                                        <div>
                                            <label for="version-name-{{ $model->id }}" class="field-label">Add a version</label>
                                            <input id="version-name-{{ $model->id }}" name="name" type="text" class="input" placeholder="1.6 TDI 105 hp" required>
                                        </div>
                                        <div>
                                            <label for="version-from-{{ $model->id }}" class="field-label">From year</label>
                                            <input id="version-from-{{ $model->id }}" name="year_from" type="number" min="1950" max="{{ now()->year + 1 }}" class="input">
                                        </div>
                                        <div>
                                            <label for="version-to-{{ $model->id }}" class="field-label">To year</label>
                                            <input id="version-to-{{ $model->id }}" name="year_to" type="number" min="1950" max="{{ now()->year + 1 }}" class="input">
                                        </div>
                                        <div>
                                            <label for="version-fuel-{{ $model->id }}" class="field-label">Fuel</label>
                                            <select id="version-fuel-{{ $model->id }}" name="fuel_type" class="input">
                                                <option value="">Not sure</option>
                                                @foreach ($fuels as $fuel)
                                                    <option value="{{ $fuel->value }}">{{ $fuel->label() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button class="btn btn-plain">Add</button>
                                    </form>
                                    @foreach ($errors->{"version{$model->id}"}->all() as $message)
                                        <p class="field-error">{{ $message }}</p>
                                    @endforeach

                                    <div class="flex flex-wrap items-end gap-3 border-t border-line pt-4">
                                        <form method="POST" action="{{ route('catalogue.models.update', $model) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            @method('PUT')
                                            <div>
                                                <label for="model-name-{{ $model->id }}" class="field-label">Model name</label>
                                                <input id="model-name-{{ $model->id }}" name="name" type="text" value="{{ $model->name }}" class="input w-44" required>
                                            </div>
                                            <div>
                                                <label for="model-type-{{ $model->id }}" class="field-label">Type</label>
                                                <select id="model-type-{{ $model->id }}" name="vehicle_type" class="input">
                                                    <option value="">Not sure</option>
                                                    @foreach ($types as $option)
                                                        <option value="{{ $option->value }}" @selected($model->vehicle_type === $option)>{{ $option->label() }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <button class="btn btn-plain">Save</button>
                                        </form>
                                        <form method="POST" action="{{ route('catalogue.models.destroy', $model) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-danger" data-confirm="Remove this model and its versions?">Remove model</button>
                                        </form>
                                    </div>
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layout.app>
