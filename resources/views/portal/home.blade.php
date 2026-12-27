@php
    use App\Enums\JobStatus;

    // What a stage means to someone waiting for their car.
    $stage = fn (JobStatus $status) => match ($status) {
        JobStatus::CheckedIn => 'With us, waiting to be looked at',
        JobStatus::Diagnosing => 'Being looked at',
        JobStatus::AwaitingApproval => 'Waiting for your answer on the estimate',
        JobStatus::AwaitingParts => 'Waiting for parts',
        JobStatus::InProgress => 'Being worked on',
        JobStatus::QualityCheck => 'Having its final checks',
        JobStatus::Ready => 'Ready to collect',
        default => $status->label(),
    };
@endphp

<x-layout.portal title="Your account">
    <x-slot:heading>Hello, {{ Str::before($customer->name, ' ') }}</x-slot:heading>

    @error('appointment')
        <p class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <div class="space-y-5">
        @if ($estimates->isNotEmpty() || $invoices->isNotEmpty())
            <section class="sheet" aria-labelledby="todo-heading">
                <h2 id="todo-heading" class="px-5 pt-5 text-xl">Waiting for you</h2>

                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($estimates as $job)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span>
                                <span class="font-medium">Estimate for your {{ $job->vehicle->make }} {{ $job->vehicle->model }}</span>
                                <span class="block text-sm text-ink-soft">{{ $job->vehicle->registration }}. Tell us what to go ahead with.</span>
                            </span>
                            <a href="{{ route('portal.estimates.show', $job) }}" class="btn btn-primary">Review the estimate</a>
                        </li>
                    @endforeach

                    @foreach ($invoices as $invoice)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span>
                                <span class="font-medium">Invoice {{ $invoice->number }}, @money($invoice->balance()) to pay</span>
                                <span class="block text-sm text-ink-soft">
                                    {{ $invoice->jobCard->vehicle->registration }}, {{ $invoice->issued_at->format('j M Y') }}@if ($invoice->due_on), due {{ $invoice->due_on->format('j M Y') }}@endif
                                    @if ($invoice->isOverdue())
                                        <span class="ml-1 rounded bg-hivis px-1.5 font-medium text-ink">Overdue</span>
                                    @endif
                                </span>
                            </span>
                            <a href="{{ route('portal.invoices.show', $invoice) }}" class="btn btn-plain">View the invoice</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($openJobs->isNotEmpty())
            <section class="sheet" aria-labelledby="workshop-heading">
                <h2 id="workshop-heading" class="px-5 pt-5 text-xl">In the workshop</h2>

                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($openJobs as $job)
                        <li class="px-5 py-3">
                            <p>
                                <x-plate :registration="$job->vehicle->registration" />
                                <span class="ml-2 font-medium">{{ $job->vehicle->title }}</span>
                            </p>
                            <p class="mt-1.5">
                                <span @class(['rounded px-1.5 font-medium', 'bg-hivis' => in_array($job->status, [JobStatus::Ready, JobStatus::AwaitingApproval], true), 'bg-bench' => ! in_array($job->status, [JobStatus::Ready, JobStatus::AwaitingApproval], true)])>{{ $stage($job->status) }}</span>
                            </p>
                            <p class="mt-1 text-sm text-ink-soft">
                                Job {{ $job->number }}, brought in {{ $job->created_at->format('j M') }}@if ($job->promised_at?->isFuture() && $job->status !== JobStatus::Ready), expected {{ $job->promised_at->format('l j M, H:i') }}@endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="sheet" aria-labelledby="appointments-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-3 px-5 pt-5">
                <h2 id="appointments-heading" class="text-xl">Appointments</h2>
                @if (config('garage.booking_enabled') && $vehicles->isNotEmpty())
                    <a href="{{ route('portal.appointments.create') }}" class="btn btn-plain">Ask for an appointment</a>
                @endif
            </div>

            @if ($appointments->isEmpty() && $requests->isEmpty())
                <p class="px-5 pt-2 pb-5 text-ink-soft">
                    Nothing is booked.
                    @unless (config('garage.booking_enabled'))
                        Call us to book your car in.
                    @endunless
                </p>
            @else
                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($appointments as $appointment)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span>
                                <span class="font-medium">{{ $appointment->scheduled_at->format('l j F, H:i') }}</span>
                                <span class="block text-sm text-ink-soft">{{ $appointment->vehicle->registration }}: {{ $appointment->reason }}</span>
                            </span>
                            <form method="POST" action="{{ route('portal.appointments.cancel', $appointment) }}">
                                @csrf
                                <button class="link cursor-pointer text-sm" data-confirm="Cancel this appointment?">Cancel it</button>
                            </form>
                        </li>
                    @endforeach

                    @foreach ($requests as $request)
                        <li class="px-5 py-3">
                            <span class="font-medium">{{ $request->preferred_at->format('l j F, H:i') }}</span>
                            <span class="ml-1 rounded bg-bench px-1.5 text-sm">Waiting for us to confirm</span>
                            <span class="block text-sm text-ink-soft">{{ $request->registration }}: {{ $request->reason }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="sheet" aria-labelledby="vehicles-heading">
            <h2 id="vehicles-heading" class="px-5 pt-5 text-xl">Your {{ Str::plural('vehicle', $vehicles->count()) }}</h2>

            @if ($vehicles->isEmpty())
                <p class="px-5 pt-2 pb-5 text-ink-soft">We have no vehicle on record for you yet.</p>
            @else
                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($vehicles as $vehicle)
                        @php
                            $contract = $vehicle->contracts->first();
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                            <span>
                                <x-plate :registration="$vehicle->registration" />
                                <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
                                <span class="mt-1 block text-sm text-ink-soft">
                                    @if ($vehicle->next_service_on)
                                        Next service due
                                        <span @class(['rounded bg-hivis px-1.5 font-medium text-ink' => $vehicle->next_service_on->lte(today())])>{{ $vehicle->next_service_on->format('j M Y') }}</span>
                                    @else
                                        No service date set
                                    @endif
                                </span>
                                @if ($contract)
                                    <span class="block text-sm text-ink-soft">
                                        {{ $contract->name }} until {{ $contract->ends_on->format('j M Y') }}:
                                        {{ $contract->services->map(fn ($service) => $service->remaining().' × '.$service->name)->implode(', ') }} left
                                    </span>
                                @endif
                            </span>
                            <a href="{{ route('portal.vehicles.show', $vehicle) }}" class="link text-[0.9375rem]">Service history</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <p class="text-[0.9375rem]">
            Not happy with something? <a href="{{ route('portal.complaints.create') }}" class="link">Tell us about it</a> and the garage will get back to you.
        </p>
    </div>
</x-layout.portal>
