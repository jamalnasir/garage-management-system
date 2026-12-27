<x-layout.app :title="$customer->name">
    <x-slot:back>
        <a href="{{ route('customers.index') }}" class="link">Customers</a>
    </x-slot:back>

    <x-slot:actions>
        @if ($customer->is_fleet)
            <a href="{{ route('fleets.show', $customer) }}" class="btn btn-plain">Fleet overview</a>
        @endif
        <a href="{{ route('customers.edit', $customer) }}" class="btn btn-plain">Edit</a>
        <a href="{{ route('customers.vehicles.create', $customer) }}" class="btn btn-primary">Add a vehicle</a>
    </x-slot:actions>

    @error('customer')
        <p class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <section class="sheet p-5">
            <h2 class="text-xl">Contact</h2>
            <dl class="mt-3 space-y-3">
                <div>
                    <dt class="text-sm text-ink-soft">Phone</dt>
                    <dd><a href="tel:{{ $customer->phone }}" class="link">{{ $customer->phone }}</a></dd>
                </div>
                @if ($customer->email)
                    <div>
                        <dt class="text-sm text-ink-soft">Email</dt>
                        <dd class="break-words">{{ $customer->email }}</dd>
                    </div>
                @endif
                @if ($customer->address)
                    <div>
                        <dt class="text-sm text-ink-soft">Address</dt>
                        <dd>{{ $customer->address }}</dd>
                    </div>
                @endif
                @if ($customer->notes)
                    <div>
                        <dt class="text-sm text-ink-soft">Notes</dt>
                        <dd class="whitespace-pre-line">{{ $customer->notes }}</dd>
                    </div>
                @endif
            </dl>

            @if (config('garage.portal_enabled'))
                <form method="POST" action="{{ route('customers.portal-link', $customer) }}" class="mt-5 border-t border-line pt-4">
                    @csrf
                    <p class="text-sm text-ink-soft">
                        {{ $customer->email ? 'This customer can sign in to their own page with their email.' : 'With no email address, this customer cannot sign in to their own page.' }}
                    </p>
                    @if ($customer->email)
                        <button class="btn btn-plain mt-2">Email a sign-in link</button>
                    @endif
                </form>
            @endif

            <div class="mt-5 border-t border-line pt-4">
                <p class="text-sm text-ink-soft">{{ $customer->isAccount() ? 'Account customer, '.$customer->payment_terms_days.' days to pay' : 'Pays on collection' }}</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums">@money($statement->total())</p>
                <p class="text-sm text-ink-soft">
                    owed on {{ $statement->invoices->count() }} {{ Str::plural('invoice', $statement->invoices->count()) }}@if ($statement->overdue() > 0), <span class="rounded bg-hivis px-1.5 font-medium text-ink">@money($statement->overdue()) overdue</span>@endif
                </p>

                @if ($statement->invoices->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('customers.statement', $customer) }}" class="btn btn-plain" target="_blank" rel="noopener">Open statement</a>
                        <form method="POST" action="{{ route('customers.statement.email', $customer) }}">
                            @csrf
                            <button class="btn btn-plain" @disabled(blank($customer->email)) @if (blank($customer->email)) title="Add an email address for this customer first" @endif>Email statement</button>
                        </form>
                    </div>
                @endif
            </div>

            @if ($customer->vehicles->isEmpty() && $customer->jobCards->isEmpty())
                <form method="POST" action="{{ route('customers.destroy', $customer) }}" class="mt-5 border-t border-line pt-4">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger" data-confirm="Delete {{ $customer->name }}? This cannot be undone.">Delete customer</button>
                </form>
            @endif
        </section>

        <div class="space-y-5">
            <section class="sheet">
                <h2 class="px-5 pt-5 text-xl">Vehicles</h2>
                @if ($customer->vehicles->isEmpty())
                    <p class="p-5 text-ink-soft">No vehicle on record yet. Add one to open a job card.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line">
                        @foreach ($customer->vehicles as $vehicle)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                                <a href="{{ route('vehicles.show', $vehicle) }}" class="group">
                                    <x-plate :registration="$vehicle->registration" />
                                    <span class="ml-2 font-medium group-hover:underline">{{ $vehicle->title }}</span>
                                </a>
                                <a href="{{ route('job-cards.create', ['vehicle' => $vehicle->id]) }}" class="btn btn-plain">Check in</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">Job cards</h2>
                @if ($customer->jobCards->isEmpty())
                    <p class="p-5 text-ink-soft">No work recorded for this customer.</p>
                @else
                    <table class="list mt-3 border-t border-line">
                        <tbody>
                            @foreach ($customer->jobCards as $jobCard)
                                <tr>
                                    <td class="whitespace-nowrap"><a href="{{ route('job-cards.show', $jobCard) }}" class="link">{{ $jobCard->number }}</a></td>
                                    <td><x-plate :registration="$jobCard->vehicle->registration" /></td>
                                    <td><x-status :status="$jobCard->status" /></td>
                                    <td class="whitespace-nowrap text-ink-soft">{{ $jobCard->created_at->format('j M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="sheet" id="complaints">
                <h2 class="px-5 pt-5 text-xl">Complaints</h2>

                @if ($customer->complaints->isEmpty())
                    <p class="px-5 pt-2 text-ink-soft">None recorded.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line">
                        @foreach ($customer->complaints as $complaint)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3">
                                <a href="{{ route('complaints.show', $complaint) }}" class="link min-w-0 flex-1">{{ Str::limit($complaint->details, 90) }}</a>
                                <span class="whitespace-nowrap text-sm text-ink-soft">
                                    {{ $complaint->received_on->format('j M Y') }},
                                    @if ($complaint->isOpen())
                                        <span class="rounded bg-hivis px-1.5 font-medium text-ink">open</span>
                                    @else
                                        resolved
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <details class="border-t border-line @if ($customer->complaints->isEmpty()) mt-4 @endif" @if ($errors->complaint->any()) open @endif>
                    <summary class="cursor-pointer px-5 py-3 font-medium">Record a complaint</summary>
                    <form method="POST" action="{{ route('customers.complaints.store', $customer) }}" class="space-y-3 px-5 pb-5">
                        @csrf

                        <div>
                            <label for="complaint-details" class="field-label">What the customer said</label>
                            <textarea id="complaint-details" name="details" rows="3" class="input" required>{{ old('details') }}</textarea>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="complaint-received" class="field-label">Received on</label>
                                <input id="complaint-received" name="received_on" type="date" value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="input" required>
                            </div>
                            @if ($customer->jobCards->isNotEmpty())
                                <div>
                                    <label for="complaint-job" class="field-label">About job (optional)</label>
                                    <select id="complaint-job" name="job_card_id" class="input">
                                        <option value="">Not about one job</option>
                                        @foreach ($customer->jobCards as $jobCard)
                                            <option value="{{ $jobCard->id }}" @selected((int) old('job_card_id') === $jobCard->id)>{{ $jobCard->number }}, {{ $jobCard->vehicle->registration }}, {{ $jobCard->created_at->format('j M Y') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>

                        @foreach ($errors->complaint->all() as $message)
                            <p class="field-error">{{ $message }}</p>
                        @endforeach

                        <button class="btn btn-plain">Record complaint</button>
                    </form>
                </details>
            </section>
        </div>
    </div>
</x-layout.app>
