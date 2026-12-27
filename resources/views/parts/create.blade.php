<x-layout.app title="Add a part">
    <x-slot:back>
        <a href="{{ route('parts.index') }}" class="link">Parts</a>
    </x-slot:back>

    <form method="POST" action="{{ route('parts.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('parts._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save part</button>
            <a href="{{ route('parts.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
