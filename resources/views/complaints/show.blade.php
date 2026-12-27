<x-layout.app :title="'Complaint from '.$complaint->customer->name">
    <x-slot:back>
        <a href="{{ route('complaints.index') }}" class="link">Complaints</a>
    </x-slot:back>

    <div class="grid max-w-5xl items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">What the customer said</h2>
                <p class="mt-2 max-w-[65ch] whitespace-pre-line">{{ $complaint->details }}</p>
                <p class="mt-3 text-sm text-ink-soft">
                    Received {{ $complaint->received_on->format('j F Y') }}{{ $complaint->from_customer ? ', sent by the customer online' : ($complaint->recordedBy ? ', recorded by '.$complaint->recordedBy->name : '') }}.
                </p>
            </section>

            @if ($assistantOn || session('reply_draft'))
                <section class="sheet p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-xl">Reply to the customer</h2>
                        @if ($assistantOn)
                            <form method="POST" action="{{ route('complaints.reply-draft', $complaint) }}">
                                @csrf
                                <button class="btn btn-plain">{{ session('reply_draft') ? 'Draft again' : 'Draft a reply' }}</button>
                            </form>
                        @endif
                    </div>

                    @error('assistant')
                        <p class="field-error" role="alert">{{ $message }}</p>
                    @enderror

                    @if (session('reply_draft'))
                        <p class="mt-3 text-sm"><span class="rounded bg-hivis px-1.5 font-medium">Draft from the assistant</span> Read it, change what is wrong, then send it yourself. It is not saved or sent from here.</p>
                        <label for="reply_draft" class="sr-only">Draft reply</label>
                        <textarea id="reply_draft" rows="9" class="input mt-2">{{ session('reply_draft') }}</textarea>
                        @if ($complaint->customer->email)
                            <p class="mt-2 text-sm text-ink-soft">Copy it into an email to <a href="mailto:{{ $complaint->customer->email }}" class="link">{{ $complaint->customer->email }}</a>.</p>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-ink-soft">The assistant writes a first draft for you to edit and send.</p>
                    @endif
                </section>
            @endif

            <section class="sheet p-5">
                @if ($complaint->isOpen())
                    <h2 class="text-xl">Resolve it</h2>
                    <form method="POST" action="{{ route('complaints.update', $complaint) }}" class="mt-3 space-y-3">
                        @csrf
                        @method('PATCH')

                        <x-field name="resolution" label="What was done" hint="For example: refitted the trim at no charge, customer called and is satisfied.">
                            <textarea id="resolution" name="resolution" rows="4" class="input" required>{{ old('resolution', $complaint->resolution) }}</textarea>
                        </x-field>

                        <button class="btn btn-primary">Mark as resolved</button>
                    </form>
                @else
                    <h2 class="text-xl">What was done</h2>
                    <p class="mt-2 max-w-[65ch] whitespace-pre-line">{{ $complaint->resolution }}</p>
                    <p class="mt-3 text-sm text-ink-soft">
                        Resolved {{ $complaint->resolved_at->format('j F Y') }}{{ $complaint->resolvedBy ? ' by '.$complaint->resolvedBy->name : '' }}.
                    </p>
                    <form method="POST" action="{{ route('complaints.update', $complaint) }}" class="mt-4">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="reopen" value="1">
                        <button class="btn btn-plain">Open again</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="sheet p-5">
            <dl class="space-y-3 text-[0.9375rem]">
                <div>
                    <dt class="text-sm text-ink-soft">State</dt>
                    <dd>
                        @if ($complaint->isOpen())
                            <span class="rounded bg-hivis px-1.5 font-medium">Open</span>
                        @else
                            Resolved
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Customer</dt>
                    <dd>
                        <a href="{{ route('customers.show', $complaint->customer) }}" class="link">{{ $complaint->customer->name }}</a>
                        <a href="tel:{{ $complaint->customer->phone }}" class="link block">{{ $complaint->customer->phone }}</a>
                    </dd>
                </div>
                @if ($complaint->jobCard)
                    <div>
                        <dt class="text-sm text-ink-soft">About job</dt>
                        <dd>
                            <a href="{{ route('job-cards.show', $complaint->jobCard) }}" class="link">{{ $complaint->jobCard->number }}</a>
                            <span class="block"><x-plate :registration="$complaint->jobCard->vehicle->registration" /></span>
                        </dd>
                    </div>
                @endif
            </dl>
        </aside>
    </div>
</x-layout.app>
