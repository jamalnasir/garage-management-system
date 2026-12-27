<x-layout.app title="Staff">
    <x-slot:actions>
        <a href="{{ route('staff.create') }}" class="btn btn-primary">Add a staff member</a>
    </x-slot:actions>

    <div class="sheet overflow-x-auto">
        <table class="list">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Account</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($staff as $user)
                    <tr @class(['text-ink-soft' => ! $user->is_active])>
                        <td><a href="{{ route('staff.edit', $user) }}" class="link">{{ $user->name }}</a></td>
                        <td>
                            {{ $user->role->label() }}
                            @if (filled($user->skills))
                                <span class="block max-w-xs text-sm text-ink-soft">{{ implode(', ', $user->skills) }}</span>
                            @endif
                        </td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->phone }}</td>
                        <td>{{ $user->is_active ? 'Active' : 'Deactivated' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layout.app>
