<x-layout.app :title="'Edit '.$user->name">
    <x-slot:back>
        <a href="{{ route('staff.index') }}" class="link">Staff</a>
    </x-slot:back>

    <form method="POST" action="{{ route('staff.update', $user) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('staff._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('staff.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>

    @if ($user->hasTwoStep())
        <form method="POST" action="{{ route('staff.two-step.reset', $user) }}" class="sheet mt-5 max-w-2xl p-5">
            @csrf
            <h2 class="font-medium">Two-step sign-in is on</h2>
            <p class="mt-1 text-sm text-ink-soft">If {{ $user->name }} has lost their phone and recovery codes, turn it off so they can sign in with their password and set it up again.</p>
            <button class="btn btn-plain mt-3" data-confirm="Turn off two-step sign-in for {{ $user->name }}?">Turn it off for them</button>
        </form>
    @endif
</x-layout.app>
