<x-layout.app :title="'Change '.$bay->name">
    <x-slot:back>
        <a href="{{ route('bays.index') }}" class="link">Bays</a>
    </x-slot:back>

    <form method="POST" action="{{ route('bays.update', $bay) }}" class="sheet max-w-xl space-y-4 p-5">
        @csrf
        @method('PUT')

        <x-field name="name" label="Name">
            <input id="name" name="name" type="text" value="{{ old('name', $bay->name) }}" class="input" required>
        </x-field>

        <x-field name="notes" label="What it is for (optional)">
            <input id="notes" name="notes" type="text" value="{{ old('notes', $bay->notes) }}" class="input">
        </x-field>

        <label class="flex items-start gap-2">
            <input type="checkbox" name="is_active" value="1" class="mt-1 size-4 accent-petrol" @checked(old('is_active', $bay->is_active))>
            <span>
                In use
                <span class="block text-sm text-ink-soft">Untick a bay that is out of action. Jobs already in it stay there, but nothing new can be planned into it.</span>
            </span>
        </label>

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('bays.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
