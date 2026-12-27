<x-layout.app :title="'Edit '.$supplier->name">
    <x-slot:back>
        <a href="{{ route('suppliers.show', $supplier) }}" class="link">Back to {{ $supplier->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('suppliers.update', $supplier) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('suppliers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('suppliers.show', $supplier) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
