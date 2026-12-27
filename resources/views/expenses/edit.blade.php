<x-layout.app title="Edit expense">
    <x-slot:back>
        <a href="{{ route('expenses.index', ['month' => $expense->spent_on->format('Y-m')]) }}" class="link">Expenses</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <form method="POST" action="{{ route('expenses.update', $expense) }}" enctype="multipart/form-data" class="sheet space-y-4 p-5">
            @csrf
            @method('PUT')

            @include('expenses._form')

            <div class="flex gap-2 pt-1">
                <button class="btn btn-primary">Save changes</button>
                <a href="{{ route('expenses.index', ['month' => $expense->spent_on->format('Y-m')]) }}" class="btn btn-plain">Cancel</a>
            </div>
        </form>

        <form method="POST" action="{{ route('expenses.destroy', $expense) }}" class="mt-4">
            @csrf
            @method('DELETE')
            <button class="btn btn-danger" data-confirm="Remove this expense?">Remove this expense</button>
        </form>
    </div>
</x-layout.app>
