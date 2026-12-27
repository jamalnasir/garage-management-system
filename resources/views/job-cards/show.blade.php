@php
    use App\Enums\Approval;
    use App\Enums\JobStatus;
    use App\Models\JobCardEvent;
    use App\Models\Photo;
    use App\Models\TimeEntry;
    use App\Support\Money;

    $status = $jobCard->status;
    $quality = $jobCard->qualityCheck;
    $steps = JobStatus::steps();
    $position = array_search($status->step(), $steps, true);
    $next = $status->next();

    $pendingLines = $jobCard->items->where('approval', Approval::Pending)->count();
    $liveLines = $jobCard->items->where('approval', '!==', Approval::Declined);
    $estimateTotal = $liveLines->sum->total;
    $approvedTotal = $jobCard->items->where('approval', Approval::Approved)->sum->total;

    // Office entries in the history name amounts and customer email
    // addresses, so the workshop sees stages, notes and its own entries.
    $history = auth()->user()->can('manage-records')
        ? $jobCard->events
        : $jobCard->events->filter(fn ($event) => $event->type !== JobCardEvent::ACTIVITY || $event->user_id === auth()->id());
    $depositTotal = $jobCard->deposits->sum('amount');
    $findings = $jobCard->inspection?->findings()->count() ?? 0;
    $minutesWorked = $jobCard->timeEntries->sum->worked();
    $hasCheckIn = $jobCard->hasCheckInReport() || $jobCard->photos->contains('kind', Photo::CHECK_IN);

    // The quality check stands between the work and "Ready" unless the owner has switched that rule off.
    $needsQualityCheck = config('garage.require_quality_check')
        && ! $quality?->isPassed()
        && in_array($status, [JobStatus::InProgress, JobStatus::QualityCheck], true);

    $qualityProblem = $quality && ! $quality->isPassed()
        ? 'The last quality check found a problem'.($quality->notes ? ': '.rtrim($quality->notes, '.').'.' : '.')
        : null;

    $guidance = match ($status) {
        JobStatus::CheckedIn => $hasCheckIn
            ? 'The vehicle is in. Start the diagnosis when a technician is free.'
            : 'Record the vehicle\'s condition while the customer is still here, then start the diagnosis.',
        JobStatus::Diagnosing => $jobCard->items->isEmpty()
            ? 'Inspect the vehicle, price the work that is needed and send the estimate to the customer.'
            : 'The work is priced. Send the estimate to the customer for their answer.',
        JobStatus::AwaitingApproval => $pendingLines > 0
            ? "{$pendingLines} ".Str::plural('line', $pendingLines).' on the estimate '.($pendingLines === 1 ? 'is' : 'are').' waiting for the customer\'s answer.'
            : 'The customer has answered every line. Start the approved work.',
        JobStatus::AwaitingParts => 'Work is paused until the parts arrive.',
        JobStatus::InProgress => $qualityProblem
            ? $qualityProblem.' Put it right, then run the check again.'
            : 'When the work is finished, run the quality check.',
        JobStatus::QualityCheck => $qualityProblem ?? 'Run the quality check to mark the vehicle ready.',
        JobStatus::Ready => 'Tell the customer, take payment and hand the vehicle over.',
        JobStatus::Delivered => 'Handed back to the customer'.($jobCard->closed_at ? ' on '.$jobCard->closed_at->format('j M Y').'.' : '.'),
        JobStatus::Cancelled => 'This job was cancelled'.($jobCard->closed_at ? ' on '.$jobCard->closed_at->format('j M Y').'.' : '.'),
    };
@endphp

<x-layout.app :title="$jobCard->number">
    <x-slot:back>
        <a href="{{ route('job-cards.index') }}" class="link">Job cards</a>
    </x-slot:back>

    <x-slot:heading>
        <span class="mr-3">{{ $jobCard->number }}</span>
        <x-plate :registration="$jobCard->vehicle->registration" class="align-middle text-xl" />
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">
            {{ $jobCard->vehicle->title }}, for {{ $jobCard->customer->name }}
        </span>
    </x-slot:heading>

    <x-slot:actions>
        @can('manage-records')
            <a href="tel:{{ $jobCard->customer->phone }}" class="btn btn-plain">Call {{ $jobCard->customer->phone }}</a>
            <a href="{{ route('job-cards.edit', $jobCard) }}" class="btn btn-plain">Edit</a>
        @endcan
    </x-slot:actions>

    {{-- Where the job stands, and the one thing to do next --}}
    <section class="sheet p-5">
        @if ($status === JobStatus::Cancelled)
            <x-status :status="$status" class="text-base" />
        @else
            <ol class="steps hidden sm:flex" aria-label="Progress of this job">
                @foreach ($steps as $i => $step)
                    <li @class(['step', 'is-done' => $i < $position, 'is-current' => $i === $position])
                        @if ($i === $position) aria-current="step" @endif>
                        <span class="step-marker">
                            @if ($i < $position)
                                <svg class="size-3.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 6.5 5 9l4.5-5.5" /></svg>
                                <span class="sr-only">Done:</span>
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <span class="px-1 leading-tight">{{ $step->shortLabel() }}</span>
                    </li>
                @endforeach
            </ol>

            <p class="sm:hidden">
                <span class="text-sm text-ink-soft">Step {{ $position + 1 }} of {{ count($steps) }}</span>
                <x-status :status="$status" class="block text-base" />
            </p>
        @endif

        <div class="mt-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-line pt-4">
            <p class="max-w-[60ch]">
                @if ($status === JobStatus::AwaitingParts)
                    <span class="mr-1 rounded bg-hivis px-1.5 text-sm font-medium">Waiting for parts</span>
                @endif
                {{ $guidance }}
                @if ($quality?->isPassed() && $status->isOpen())
                    <span class="text-ink-soft">Quality check passed {{ $quality->passed_at->format('j M, H:i') }}@if ($quality->checkedBy) by {{ $quality->checkedBy->name }}@endif.</span>
                @endif
            </p>

            @can('work', $jobCard)
                <div class="flex flex-wrap items-center gap-2">
                    @if ($needsQualityCheck)
                        <a href="{{ route('job-cards.quality.edit', $jobCard) }}" class="btn btn-primary">Run the quality check</a>
                    @elseif ($next)
                        <form method="POST" action="{{ route('job-cards.status', $jobCard) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $next->value }}">
                            <button class="btn btn-primary">
                                {{ match ($next) {
                                    JobStatus::Diagnosing => 'Start the diagnosis',
                                    JobStatus::AwaitingApproval => 'Mark as waiting for approval',
                                    JobStatus::InProgress => $status === JobStatus::AwaitingParts ? 'Parts are here, resume work' : 'Start the work',
                                    JobStatus::QualityCheck => 'Work is finished',
                                    JobStatus::Ready => 'Mark as ready for pickup',
                                    JobStatus::Delivered => 'Hand over to the customer',
                                    default => 'Move to '.$next->label(),
                                } }}
                            </button>
                        </form>
                    @endif

                    <details class="relative">
                        <summary class="btn btn-plain list-none">Other stage</summary>
                        <form method="POST" action="{{ route('job-cards.status', $jobCard) }}"
                              class="absolute right-0 z-20 mt-1.5 w-72 rounded-lg border border-line bg-paper p-3" style="box-shadow: 0 12px 28px -8px rgb(23 33 43 / 0.35);">
                            @csrf
                            @method('PATCH')
                            <label for="status" class="field-label">Move this job to</label>
                            <select id="status" name="status" class="input">
                                @foreach ($statuses as $option)
                                    <option value="{{ $option->value }}" @selected($option === $status)>{{ $option->label() }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-plain mt-2 w-full">Move</button>
                        </form>
                    </details>
                </div>
            @endcan
        </div>

        @error('status')
            <p class="field-error" role="alert">{{ $message }}</p>
        @enderror
    </section>

    <div class="jump-bar no-print mt-4" aria-label="Sections of this job card" data-tabs>
        <a href="#details">Details</a>
        <a href="#check-in">Check-in <span class="hint">{{ $hasCheckIn ? 'Recorded' : 'Not recorded' }}</span></a>
        <a href="#inspection">
            Inspection
            @if (! $jobCard->inspection)
                <span class="hint">Not started</span>
            @elseif (! $jobCard->inspection->isComplete())
                <span class="hint">Unfinished</span>
            @else
                <span @class(['hint', 'is-flagged' => $findings > 0])>{{ $findings > 0 ? $findings.' to fix' : 'All good' }}</span>
            @endif
        </a>
        <a href="#estimate">
            Estimate
            @if ($jobCard->items->isEmpty())
                <span class="hint">Not priced</span>
            @elseif ($pendingLines > 0)
                <span class="hint is-flagged">{{ $pendingLines }} waiting</span>
            @else
                <span class="hint">@can('manage-records') @money($estimateTotal) @else {{ $liveLines->count() }} {{ Str::plural('line', $liveLines->count()) }} @endcan</span>
            @endif
        </a>
        <a href="#time">Time <span class="hint">{{ $minutesWorked > 0 ? TimeEntry::format($minutesWorked) : 'None yet' }}</span></a>
        <a href="#history">History <span class="hint">{{ $history->count() }}</span></a>
    </div>

    <div class="has-jump-bar mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="min-w-0 space-y-5">
            @if ($jobCard->warrantyInvoice)
                <p class="rounded-md border-l-4 border-hivis bg-paper px-4 py-3 text-[0.9375rem]">
                    <span class="font-medium">Warranty return.</span>
                    This job puts right work billed on
                    @can('manage-records')
                        <a href="{{ route('invoices.show', $jobCard->warrantyInvoice) }}" class="link">{{ $jobCard->warrantyInvoice->number }}</a>
                    @else
                        {{ $jobCard->warrantyInvoice->number }}
                    @endcan
                    of {{ $jobCard->warrantyInvoice->issued_at->format('j M Y') }}{{ $jobCard->warrantyInvoice->warranty_until ? ', guaranteed until '.$jobCard->warrantyInvoice->warranty_until->format('j M Y') : '' }}.
                    Price the work at zero unless the fault is new.
                </p>
            @endif

            @if ($jobCard->isWarrantyReturn())
                <section class="sheet p-5" id="warranty">
                    <h2 class="text-xl">Why it came back</h2>

                    @can('manage-records')
                        <form method="POST" action="{{ route('job-cards.warranty.update', $jobCard) }}" class="mt-3 space-y-4">
                            @csrf
                            @method('PUT')

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="warranty_cause" class="field-label">Cause</label>
                                    <select id="warranty_cause" name="warranty_cause" class="input">
                                        <option value="">Not decided yet</option>
                                        @foreach (App\Enums\WarrantyCause::cases() as $cause)
                                            <option value="{{ $cause->value }}" @selected(old('warranty_cause', $jobCard->warranty_cause?->value) === $cause->value)>{{ $cause->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="warranty_notes" class="field-label">What was found (optional)</label>
                                    <input id="warranty_notes" name="warranty_notes" type="text" value="{{ old('warranty_notes', $jobCard->warranty_notes) }}" class="input">
                                </div>
                            </div>

                            <fieldset class="rounded-md border border-line p-4">
                                <legend class="px-1 text-sm font-medium">For a faulty part: claim on the supplier</legend>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label for="warranty_supplier_id" class="field-label">Supplier</label>
                                        <select id="warranty_supplier_id" name="warranty_supplier_id" class="input">
                                            <option value="">None</option>
                                            @foreach ($suppliers as $supplier)
                                                <option value="{{ $supplier->id }}" @selected((int) old('warranty_supplier_id', $jobCard->warranty_supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="warranty_recovery" class="field-label">Where it stands</label>
                                        <select id="warranty_recovery" name="warranty_recovery" class="input">
                                            <option value="">No claim</option>
                                            @foreach (App\Enums\WarrantyRecovery::cases() as $recovery)
                                                <option value="{{ $recovery->value }}" @selected(old('warranty_recovery', $jobCard->warranty_recovery?->value) === $recovery->value)>{{ $recovery->label() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="warranty_recovered" class="field-label">Amount recovered</label>
                                        <input id="warranty_recovered" name="warranty_recovered" type="number" step="0.01" min="0" value="{{ old('warranty_recovered', $jobCard->warranty_recovered > 0 ? Money::toInput($jobCard->warranty_recovered) : '') }}" class="input">
                                    </div>
                                </div>
                                <p class="field-hint">Only for a faulty part.</p>
                            </fieldset>

                            @foreach ($errors->warranty->all() as $message)
                                <p class="field-error">{{ $message }}</p>
                            @endforeach

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <button class="btn btn-plain">Save</button>
                                @if ($jobCard->partsCost() > 0)
                                    <span class="text-sm text-ink-soft">Parts used on this return so far cost the garage @money($jobCard->partsCost()).</span>
                                @endif
                            </div>
                        </form>
                    @else
                        <p class="mt-2 text-[0.9375rem]">{{ $jobCard->warranty_cause?->label() ?? 'The cause has not been recorded yet.' }}</p>
                        @if ($jobCard->warranty_notes)
                            <p class="mt-1 text-[0.9375rem] text-ink-soft">{{ $jobCard->warranty_notes }}</p>
                        @endif
                    @endcan
                </section>
            @endif

            <section class="sheet jump-target p-5" id="details">
                <h2 class="text-xl">What the customer reported</h2>
                <p class="mt-2 max-w-[70ch] whitespace-pre-line">{{ $jobCard->complaint }}</p>

                <h3 class="mt-5 font-medium">Diagnosis</h3>
                @if (filled($jobCard->diagnosis))
                    <p class="mt-1 max-w-[70ch] whitespace-pre-line">{{ $jobCard->diagnosis }}</p>
                @else
                    <p class="mt-1 text-ink-soft">
                        Not recorded yet.
                        @can('manage-records')
                            <a href="{{ route('job-cards.edit', $jobCard) }}" class="link">Add what the technician found</a>
                        @endcan
                    </p>
                @endif
            </section>

            @include('job-cards._check-in')

            @include('job-cards._inspection')

            @include('job-cards._estimate')

            @include('job-cards._time')

            <section class="sheet jump-target p-5" id="history">
                <h2 class="text-xl">History</h2>

                @can('work', $jobCard)
                    <form method="POST" action="{{ route('job-cards.notes.store', $jobCard) }}" class="mt-3">
                        @csrf
                        <label for="body" class="sr-only">Add a note</label>
                        <textarea id="body" name="body" rows="2" class="input" placeholder="Add a note for the team" required>{{ old('body') }}</textarea>
                        @error('body')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                        <button class="btn btn-plain mt-2">Add note</button>
                    </form>
                @endcan

                <ol class="mt-5 space-y-4">
                    @foreach ($history as $event)
                        <li @class(['border-l-2 pl-4', 'border-petrol' => $event->type === JobCardEvent::NOTE, 'border-line' => $event->type !== JobCardEvent::NOTE])>
                            <p class="text-sm text-ink-soft">
                                {{ $event->created_at->format('j M, H:i') }}
                                @if ($event->user)
                                    by {{ $event->user->name }}
                                @endif
                            </p>
                            @if ($event->type === JobCardEvent::NOTE)
                                <p class="mt-0.5 max-w-[70ch] whitespace-pre-line">{{ $event->body }}</p>
                            @elseif ($event->type === JobCardEvent::ACTIVITY)
                                <p class="mt-0.5 text-[0.9375rem] text-ink-soft">{{ $event->body }}</p>
                            @elseif ($event->type === JobCardEvent::OPENED)
                                <p class="mt-0.5 text-[0.9375rem] text-ink-soft">Vehicle checked in.</p>
                            @else
                                <p class="mt-0.5 text-[0.9375rem] text-ink-soft">Moved from {{ $event->from_status->label() }} to {{ $event->to_status->label() }}.</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-5 xl:sticky xl:top-16">
            <section class="sheet p-5">
                <h2 class="text-xl">At a glance</h2>

                <dl class="mt-3 space-y-3 text-[0.9375rem]">
                    <div>
                        <dt class="text-sm text-ink-soft">Promised for</dt>
                        <dd>
                            @if ($jobCard->promised_at)
                                {{ $jobCard->promised_at->format('D j M, H:i') }}
                                @if ($jobCard->isOverdue())
                                    <span class="ml-1 rounded bg-hivis px-1.5 text-sm font-medium">Late</span>
                                @endif
                            @else
                                <span class="text-ink-soft">No time promised</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Technician</dt>
                        <dd @class(['text-ink-soft' => ! $jobCard->technician])>{{ $jobCard->technician?->name ?? 'Unassigned' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Workshop plan</dt>
                        <dd>
                            @if ($jobCard->bay || $jobCard->planned_start)
                                {{ $jobCard->bay?->name ?? 'No bay' }}@if ($jobCard->planned_start), from {{ $jobCard->planned_start->format('D j M, H:i') }}@endif
                                @if ($jobCard->planned_hours)
                                    <span class="block text-sm text-ink-soft">{{ App\Support\Capacity::hours($jobCard->planned_hours) }} {{ Str::plural('hour', $jobCard->planned_hours) }} planned</span>
                                @endif
                            @else
                                <span class="text-ink-soft">Not planned</span>
                            @endif
                            @can('manage-records')
                                @if ($jobCard->status->isOpen())
                                    <a href="{{ route('planner', $jobCard->planned_start ? ['date' => $jobCard->planned_start->toDateString()] : []) }}" class="link block text-sm">Open the planner</a>
                                @endif
                            @endcan
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Customer</dt>
                        <dd>
                            @can('manage-records')
                                <a href="{{ route('customers.show', $jobCard->customer) }}" class="link">{{ $jobCard->customer->name }}</a>
                                <span class="block"><a href="tel:{{ $jobCard->customer->phone }}" class="link">{{ $jobCard->customer->phone }}</a></span>
                            @else
                                {{ $jobCard->customer->name }}
                            @endcan
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Vehicle</dt>
                        <dd>
                            {{ $jobCard->vehicle->title }}
                            @if ($jobCard->vehicle->specification())
                                <span class="block text-sm">{{ $jobCard->vehicle->specification() }}</span>
                            @endif
                            <span class="block text-sm text-ink-soft">
                                {{ $jobCard->vehicle->color ?? 'Colour not recorded' }}@if ($jobCard->odometer !== null), {{ number_format($jobCard->odometer) }} on the odometer @endif @if ($jobCard->vehicle->vin)<br>VIN {{ $jobCard->vehicle->vin }}@endif
                            </span>
                            @can('manage-records')
                                <a href="{{ route('vehicles.show', $jobCard->vehicle) }}" class="link text-sm">Service history</a>
                            @endcan
                        </dd>
                    </div>
                    <div>
                        @if ($jobCard->order_number)
                            <dt class="text-sm text-ink-soft">Customer's order number</dt>
                            <dd class="mb-3">{{ $jobCard->order_number }}</dd>
                        @endif
                        @if ($jobCard->vehicle->fleet_number || $jobCard->vehicle->driver_name)
                            <dt class="text-sm text-ink-soft">Fleet vehicle</dt>
                            <dd class="mb-3">
                                {{ collect([$jobCard->vehicle->fleet_number ? 'Unit '.$jobCard->vehicle->fleet_number : null, $jobCard->vehicle->driver_name ? 'driver '.$jobCard->vehicle->driver_name : null])->filter()->implode(', ') }}
                                @if ($jobCard->vehicle->driver_phone && auth()->user()->can('manage-records'))
                                    <span class="block"><a href="tel:{{ $jobCard->vehicle->driver_phone }}" class="link">{{ $jobCard->vehicle->driver_phone }}</a></span>
                                @endif
                            </dd>
                        @endif
                        <dt class="text-sm text-ink-soft">Opened</dt>
                        <dd>{{ $jobCard->created_at->format('j M Y, H:i') }}@if ($jobCard->openedBy) by {{ $jobCard->openedBy->name }}@endif</dd>
                    </div>
                </dl>
            </section>

            {{-- Prices and what the customer has paid are for the front desk. --}}
            @if (auth()->user()->can('manage-records') && ($jobCard->items->isNotEmpty() || $depositTotal > 0 || $jobCard->invoices->isNotEmpty()))
                <section class="sheet p-5">
                    <h2 class="text-xl">Money</h2>

                    <dl class="mt-3 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 text-[0.9375rem]">
                        <dt class="text-ink-soft">Estimate</dt>
                        <dd class="amount">@money($estimateTotal)</dd>
                        <dt class="text-ink-soft">Approved so far</dt>
                        <dd class="amount">@money($approvedTotal)</dd>
                        @if ($depositTotal > 0)
                            <dt class="text-ink-soft">Deposit held</dt>
                            <dd class="amount">@money($depositTotal)</dd>
                        @endif
                    </dl>

                    @can('manage-records')
                        @foreach ($jobCard->invoices as $issued)
                            <p class="mt-3 flex items-baseline justify-between gap-3 border-t border-line pt-3 text-[0.9375rem]">
                                <a href="{{ route('invoices.show', $issued) }}" class="link">{{ $issued->isExcess() ? 'Excess invoice' : 'Invoice' }} {{ $issued->number }}</a>
                                <span>
                                    @if ($issued->isPaid())
                                        <span class="text-ink-soft">Paid</span>
                                    @else
                                        <span class="font-medium tabular-nums">@money($issued->balance())</span> <span class="text-ink-soft">to pay</span>
                                    @endif
                                </span>
                            </p>
                        @endforeach
                    @endcan

                    <p class="mt-3 text-sm text-ink-soft"><a href="#estimate" class="link">Go to the estimate</a></p>
                </section>
            @endif

            @if ($jobCard->isInsuranceClaim())
                <section class="sheet p-5" id="claim">
                    <h2 class="text-xl">Insurance claim</h2>
                    <p class="mt-2 font-medium">
                        @can('manage-records')
                            <a href="{{ route('insurers.show', $jobCard->insurer) }}" class="link">{{ $jobCard->insurer->name }}</a>
                        @else
                            {{ $jobCard->insurer->name }}
                        @endcan
                    </p>
                    <dl class="mt-2 grid grid-cols-2 gap-y-2 text-[0.9375rem]">
                        <dt class="text-ink-soft">Claim number</dt>
                        <dd>{{ $jobCard->claim_number ?? 'Not recorded' }}</dd>
                        @can('manage-records')
                            <dt class="text-ink-soft">Policy excess</dt>
                            <dd>@money($jobCard->excess)</dd>
                        @endcan
                    </dl>
                    <p class="mt-3 text-sm text-ink-soft">The insurer is invoiced for the work less the excess; the owner is invoiced for the excess.</p>

                    @php
                        $claimStatus = $jobCard->claim_status ?? App\Enums\ClaimStatus::Reported;
                        $overBy = $jobCard->overAuthorisedBy();
                    @endphp

                    <p class="mt-4 border-t border-line pt-4">
                        <span @class(['rounded px-1.5 font-medium', 'bg-hivis' => $claimStatus !== App\Enums\ClaimStatus::Authorised, 'bg-bench' => $claimStatus === App\Enums\ClaimStatus::Authorised])>{{ $claimStatus->label() }}</span>
                    </p>
                    @if ($jobCard->authorised_amount !== null && auth()->user()->can('manage-records'))
                        <p class="mt-2 text-[0.9375rem]">
                            Authorised for {{ Money::format($jobCard->authorised_amount) }}{{ $jobCard->authorisation_reference ? ', reference '.$jobCard->authorisation_reference : '' }}.
                        </p>
                    @endif
                    @if ($overBy && auth()->user()->can('manage-records'))
                        <p class="mt-2 text-[0.9375rem]"><span class="rounded bg-hivis px-1.5 font-medium">@money($overBy) over</span> The approved work is more than the insurer authorised. Get the extra agreed before going on.</p>
                    @endif
                    @if ($jobCard->assessor_name)
                        <p class="mt-2 text-sm text-ink-soft">
                            Assessor {{ $jobCard->assessor_name }}{{ $jobCard->assessed_on ? ', '.($jobCard->assessed_on->isFuture() ? 'coming' : 'came').' '.$jobCard->assessed_on->format('j M Y') : '' }}
                            @if ($jobCard->assessor_phone && auth()->user()->can('manage-records'))
                                <a href="tel:{{ $jobCard->assessor_phone }}" class="link ml-1">{{ $jobCard->assessor_phone }}</a>
                            @endif
                        </p>
                    @endif

                    @can('manage-records')
                        <details class="mt-3" @if ($errors->claim->any()) open @endif>
                            <summary class="link cursor-pointer text-sm">Update the claim</summary>
                            <form method="POST" action="{{ route('job-cards.claim.update', $jobCard) }}" class="mt-3 space-y-3">
                                @csrf
                                @method('PUT')
                                <div>
                                    <label for="claim_status" class="field-label">Stage</label>
                                    <select id="claim_status" name="claim_status" class="input">
                                        @foreach (App\Enums\ClaimStatus::cases() as $option)
                                            <option value="{{ $option->value }}" @selected(old('claim_status', $claimStatus->value) === $option->value)>{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="authorised_amount" class="field-label">Amount authorised</label>
                                        <input id="authorised_amount" name="authorised_amount" type="number" step="0.01" min="0" value="{{ old('authorised_amount', $jobCard->authorised_amount !== null ? Money::toInput($jobCard->authorised_amount) : '') }}" class="input">
                                    </div>
                                    <div>
                                        <label for="authorisation_reference" class="field-label">Their reference</label>
                                        <input id="authorisation_reference" name="authorisation_reference" type="text" value="{{ old('authorisation_reference', $jobCard->authorisation_reference) }}" class="input" maxlength="60">
                                    </div>
                                </div>
                                <div>
                                    <label for="assessor_name" class="field-label">Assessor</label>
                                    <input id="assessor_name" name="assessor_name" type="text" value="{{ old('assessor_name', $jobCard->assessor_name) }}" class="input">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="assessor_phone" class="field-label">Assessor's phone</label>
                                        <input id="assessor_phone" name="assessor_phone" type="tel" value="{{ old('assessor_phone', $jobCard->assessor_phone) }}" class="input">
                                    </div>
                                    <div>
                                        <label for="assessed_on" class="field-label">Assessment date</label>
                                        <input id="assessed_on" name="assessed_on" type="date" value="{{ old('assessed_on', $jobCard->assessed_on?->toDateString()) }}" class="input">
                                    </div>
                                </div>
                                @foreach ($errors->claim->all() as $message)
                                    <p class="field-error">{{ $message }}</p>
                                @endforeach
                                <button class="btn btn-plain">Save claim</button>
                            </form>
                        </details>
                    @endcan
                </section>
            @endif
        </aside>
    </div>
</x-layout.app>
