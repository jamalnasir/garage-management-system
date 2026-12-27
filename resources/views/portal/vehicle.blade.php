<x-layout.portal :title="$vehicle->registration" :back="true">
    <x-slot:heading>
        <x-plate :registration="$vehicle->registration" class="align-middle text-xl" />
        <span class="ml-2 align-middle">{{ $vehicle->title }}</span>
    </x-slot:heading>

    <section class="sheet">
        <h2 class="px-5 pt-5 text-xl">Service history</h2>

        @if ($jobs->isEmpty())
            <p class="px-5 pt-2 pb-5 text-ink-soft">No finished work is on record for this vehicle yet.</p>
        @else
            <ul class="mt-3 divide-y divide-line border-t border-line">
                @foreach ($jobs as $job)
                    <li class="px-5 py-4">
                        <p class="flex flex-wrap items-baseline justify-between gap-x-4">
                            <span class="font-medium">{{ $job->closed_at->format('j F Y') }}</span>
                            <span class="text-sm text-ink-soft">Job {{ $job->number }}@if ($job->odometer !== null), odometer {{ number_format($job->odometer) }}@endif</span>
                        </p>

                        @forelse ($job->invoices as $invoice)
                            <ul class="mt-2 list-disc pl-5 text-[0.9375rem]">
                                @foreach ($invoice->items as $item)
                                    <li>{{ $item->description }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-2 text-sm">
                                <a href="{{ route('portal.invoices.show', $invoice) }}" class="link">Invoice {{ $invoice->number }}</a>
                                <span class="text-ink-soft">@money($invoice->total)</span>
                            </p>
                        @empty
                            <p class="mt-2 max-w-[60ch] text-[0.9375rem]">{{ $job->complaint }}</p>
                        @endforelse
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layout.portal>
