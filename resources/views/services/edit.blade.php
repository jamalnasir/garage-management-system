<x-layout.app :title="'Edit '.$service->name">
    <x-slot:back>
        <a href="{{ route('services.index') }}" class="link">Services</a>
    </x-slot:back>

    <form method="POST" action="{{ route('services.update', $service) }}" class="sheet max-w-2xl space-y-4 p-5">
        @csrf
        @method('PUT')

        @include('services._form')

        <p class="text-sm text-ink-soft">Changes apply to estimates from now on. Lines already on a job card keep their price.</p>

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('services.index') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.app>
