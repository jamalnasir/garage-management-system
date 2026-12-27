<x-layout.app title="Vehicle list">
    <p class="mb-4 max-w-[70ch] text-ink-soft">
        The makes, models and versions offered when a vehicle is added. {{ $makes->count() }} {{ Str::plural('make', $makes->count()) }}
        and {{ number_format($modelCount) }} {{ Str::plural('model', $modelCount) }} so far. Anything new typed on a vehicle is added here automatically.
    </p>

    @if ($empty)
        <div class="sheet max-w-2xl p-5">
            <h2 class="text-xl">The list is empty</h2>
            <p class="mt-2">Start with the list that comes with the system: about 60 makes and 700 models sold around the world. You can add to it afterwards.</p>
            <form method="POST" action="{{ route('catalogue.starter-list') }}" class="mt-4">
                @csrf
                <button class="btn btn-primary">Load the starter list</button>
            </form>
        </div>
    @else
        <div class="mb-5 flex flex-wrap items-end gap-x-6 gap-y-3">
            <form method="GET" class="flex gap-2">
                <label for="q" class="sr-only">Search makes and models</label>
                <input id="q" name="q" type="search" value="{{ $term }}" class="input w-64" placeholder="Make or model">
                <button class="btn btn-plain">Search</button>
            </form>

            <form method="POST" action="{{ route('catalogue.makes.store') }}" class="flex gap-2">
                @csrf
                <label for="name" class="sr-only">New make</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input w-52" placeholder="Add a make" required>
                <button class="btn btn-plain">Add</button>
            </form>
        </div>
        @error('name')
            <p class="field-error -mt-3 mb-4">{{ $message }}</p>
        @enderror

        @if ($matches->isNotEmpty())
            <section class="sheet mb-5">
                <h2 class="px-5 pt-5 text-xl">Models matching “{{ $term }}”</h2>
                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($matches as $model)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 px-5 py-2.5">
                            <a href="{{ route('catalogue.show', $model->make) }}#model-{{ $model->id }}" class="link">{{ $model->make->name }} {{ $model->name }}</a>
                            <span class="text-sm text-ink-soft">{{ $model->vehicle_type?->label() }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($makes->isEmpty())
            <p class="sheet p-6 text-ink-soft">No make or model matches “{{ $term }}”. Add it above, or just type it when adding a vehicle.</p>
        @else
            <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($makes as $make)
                    <li>
                        <a href="{{ route('catalogue.show', $make) }}" class="sheet flex items-baseline justify-between gap-3 px-4 py-3 hover:border-ink-soft">
                            <span class="font-medium">{{ $make->name }}</span>
                            <span class="text-sm text-ink-soft">{{ $make->models_count }} {{ Str::plural('model', $make->models_count) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</x-layout.app>
