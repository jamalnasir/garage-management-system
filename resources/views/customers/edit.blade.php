<x-layout.app :title="'Edit '.$customer->name">
    <x-slot:back>
        <a href="{{ route('customers.show', $customer) }}" class="link">Back to {{ $customer->name }}</a>
    </x-slot:back>

    <form method="POST" action="{{ route('customers.update', $customer) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('customers._form')

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('customers.show', $customer) }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
