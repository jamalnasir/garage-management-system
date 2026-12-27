<x-field name="name" label="Name">
    <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" class="input" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="email" label="Email" hint="They sign in with this.">
        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" class="input" required>
    </x-field>

    <x-field name="phone" label="Phone (optional)">
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" class="input">
    </x-field>
</div>

<x-field name="role" label="Role" hint="Owners see everything. Service advisors handle customers, job cards and money. Technicians work the jobs assigned to them. Parts and stock staff see only the stores.">
    <select id="role" name="role" class="input max-w-xs">
        @foreach ($roles as $role)
            <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
        @endforeach
    </select>
</x-field>

<label class="flex items-start gap-2">
    <input type="checkbox" name="can_view_reports" value="1" class="mt-1 size-4 accent-petrol" @checked(old('can_view_reports', $user->can_view_reports))>
    <span>
        Can see reports
        <span class="block text-sm text-ink-soft">For a service advisor you trust with sales, profit and tax figures. Owners always can.</span>
    </span>
</label>

<fieldset class="rounded-md border border-line p-4">
    <legend class="px-1 text-sm font-medium">For technicians</legend>

    @php
        $chosenSkills = old('skills', $user->skills ?? []);
    @endphp

    <p class="field-label">Skills</p>
    <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2">
        @foreach (array_unique([...$skills, ...$chosenSkills]) as $skill)
            <label class="flex items-center gap-2 text-[0.9375rem]">
                <input type="checkbox" name="skills[]" value="{{ $skill }}" class="size-4 accent-petrol" @checked(in_array($skill, $chosenSkills, true))>
                {{ $skill }}
            </label>
        @endforeach
    </div>

    <x-field name="skills_other" label="Other skills (optional)" hint="Separate them with commas." class="mt-3">
        <input id="skills_other" name="skills_other" type="text" value="{{ old('skills_other') }}" class="input" placeholder="Diesel injection, Classic cars">
    </x-field>
    @error('skills.*')
        <p class="field-error">{{ $message }}</p>
    @enderror

    <x-field name="commission_rate" label="Commission on labour (%)" hint="On labour invoiced for their jobs. 0 for none." class="mt-4">
        <input id="commission_rate" name="commission_rate" type="number" step="0.5" min="0" max="100" value="{{ old('commission_rate', $user->commission_rate + 0) }}" class="input max-w-32">
    </x-field>
</fieldset>

<x-field name="password" :label="$user->exists ? 'New password' : 'Password'" :hint="$user->exists ? 'Leave empty to keep the current password.' : 'At least 8 characters. Share it with them in person.'">
    <input id="password" name="password" type="password" class="input max-w-xs" autocomplete="new-password" @required(! $user->exists)>
</x-field>

<label class="flex items-center gap-2">
    <input type="checkbox" name="is_active" value="1" class="size-4 accent-petrol" @checked(old('is_active', $user->is_active))>
    Can sign in
</label>
