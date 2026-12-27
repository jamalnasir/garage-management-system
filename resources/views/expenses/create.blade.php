<x-layout.app title="Record an expense">
    <x-slot:back>
        <a href="{{ route('expenses.index') }}" class="link">Expenses</a>
    </x-slot:back>

    <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="sheet max-w-2xl space-y-4 p-5">
        @csrf

        @include('expenses._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Record expense</button>
            <a href="{{ route('expenses.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
