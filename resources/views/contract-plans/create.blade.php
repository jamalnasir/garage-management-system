<x-layout.app title="Add a contract plan">
    <x-slot:back>
        <a href="{{ route('contract-plans.index') }}" class="link">Contract plans</a>
    </x-slot:back>

    <form method="POST" action="{{ route('contract-plans.store') }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('contract-plans._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save plan</button>
            <a href="{{ route('contract-plans.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
