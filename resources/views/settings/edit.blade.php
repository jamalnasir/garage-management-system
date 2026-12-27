@php
    $sections = [
        'garage' => ['The garage', ['name', 'logo', 'address', 'phone', 'phone_country_code']],
        'region' => ['Region', ['currency', 'timezone']],
        'tax' => ['Tax and invoices', ['tax_label', 'tax_rate', 'tax_number', 'invoice_title', 'warranty_months', 'estimate_valid_days']],
        'reminders' => ['Reminders', ['service_interval_months', 'service_reminder_days', 'payment_reminder_days']],
        'booking' => ['Booking and portal', ['booking_opens', 'booking_closes', 'booking_closed_days']],
        'messages' => ['Messages to customers', ['customer_updates', 'review_url']],
        'checklists' => ['Workshop', ['workday_hours', 'inspection_items', 'quality_items']],
        'assistant' => ['Assistant', ['ai_provider', 'ai_model']],
    ];
@endphp

<x-layout.app title="Settings">
    <div class="grid items-start gap-x-8 gap-y-5 lg:grid-cols-[13rem_minmax(0,42rem)]">
        <div class="section-nav no-print flex gap-1 overflow-x-auto pb-1 lg:sticky lg:top-5 lg:block lg:space-y-0.5 lg:overflow-visible lg:pb-0" aria-label="Settings sections" data-tabs>
            @foreach ($sections as $id => [$label, $fields])
                <a href="#{{ $id }}" class="shrink-0" @if ($errors->hasAny($fields)) data-tab-attention @endif>
                    {{ $label }}
                    @if ($errors->hasAny($fields))
                        <span class="ml-1 rounded bg-rust px-1.5 text-xs font-semibold text-white">Fix</span>
                    @endif
                </a>
            @endforeach
            <a href="#connections" class="shrink-0">Connections</a>
        </div>

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="space-y-5" data-warn-unsaved>
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="rounded-md border-l-4 border-rust bg-paper px-4 py-3" role="alert">
                <p class="font-medium">Nothing was saved. {{ $errors->count() }} {{ Str::plural('setting', $errors->count()) }} {{ $errors->count() === 1 ? 'needs' : 'need' }} correcting:</p>
                <ul class="mt-1 list-disc pl-5 text-[0.9375rem]">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="sheet jump-target space-y-4 p-5" id="garage">
            <h2 class="text-xl">The garage</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">How the garage appears to customers on invoices, emails and the pages they open.</p>

            <x-field name="name" label="Name" hint="Shown in the menu, on invoices and in emails to customers.">
                <input id="name" name="name" type="text" value="{{ old('name', $settings['name']) }}" class="input" required>
            </x-field>

            <x-field name="logo" label="Logo" hint="PNG or JPEG, up to 1 MB. Shown on invoices, on the pages customers open from an email and on the sign-in page.">
                @if (App\Support\Logo::exists())
                    <div class="mb-2 flex items-center gap-4">
                        <img src="{{ App\Support\Logo::url() }}" alt="Current logo" class="max-h-16 max-w-48 rounded border border-line bg-paper p-1">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remove_logo" value="1" class="size-4 accent-petrol">
                            Remove the logo
                        </label>
                    </div>
                @endif
                <input id="logo" name="logo" type="file" accept="image/png,image/jpeg" class="input">
            </x-field>

            <x-field name="address" label="Address" hint="Printed in the invoice header.">
                <input id="address" name="address" type="text" value="{{ old('address', $settings['address']) }}" class="input">
            </x-field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="phone" label="Phone">
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $settings['phone']) }}" class="input">
                </x-field>

                <x-field name="phone_country_code" label="Country calling code" hint="Digits only, such as 44 or 971. Lets WhatsApp links work for customer numbers saved without it.">
                    <input id="phone_country_code" name="phone_country_code" type="text" inputmode="numeric" value="{{ old('phone_country_code', $settings['phone_country_code']) }}" class="input max-w-32">
                </x-field>
            </div>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="region">
            <h2 class="text-xl">Region</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">Set these before the garage starts using the system.</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="currency" label="Currency" hint="Changing this does not convert amounts already entered.">
                    <select id="currency" name="currency" class="input">
                        @foreach ($currencies as $code => $name)
                            <option value="{{ $code }}" @selected(old('currency', $settings['currency']) === $code)>{{ $name }} ({{ $code }})</option>
                        @endforeach
                    </select>
                </x-field>

                <x-field name="timezone" label="Time zone" hint="Set this once, before the garage starts using the system.">
                    <select id="timezone" name="timezone" class="input">
                        @foreach ($timezones as $timezone)
                            <option value="{{ $timezone }}" @selected(old('timezone', $settings['timezone']) === $timezone)>{{ str_replace('_', ' ', $timezone) }}</option>
                        @endforeach
                    </select>
                </x-field>
            </div>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="tax">
            <h2 class="text-xl">Tax and invoices</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">How tax is charged and what is printed on invoices.</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="tax_label" label="Tax name" hint="What the tax is called where you trade: VAT, GST, Sales tax.">
                    <input id="tax_label" name="tax_label" type="text" value="{{ old('tax_label', $settings['tax_label']) }}" class="input" required>
                </x-field>

                <x-field name="tax_rate" label="Rate, in percent" hint="Enter 0 if the garage does not charge tax.">
                    <input id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="100" value="{{ old('tax_rate', $settings['tax_rate'] + 0) }}" class="input max-w-32" required>
                </x-field>
            </div>

            <label class="flex items-start gap-2">
                <input type="checkbox" name="tax_inclusive" value="1" class="mt-1 size-4 accent-petrol" @checked(old('tax_inclusive', $settings['tax_inclusive']))>
                <span>
                    Prices already include tax
                    <span class="block text-sm text-ink-soft">Leave off if tax is added on top of the prices typed into estimates.</span>
                </span>
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="tax_number" label="Tax registration number" hint="Printed on every invoice when filled in.">
                    <input id="tax_number" name="tax_number" type="text" value="{{ old('tax_number', $settings['tax_number']) }}" class="input">
                </x-field>

                <x-field name="invoice_title" label="Invoice heading" hint="Some countries require “Tax invoice”.">
                    <input id="invoice_title" name="invoice_title" type="text" value="{{ old('invoice_title', $settings['invoice_title']) }}" class="input" required>
                </x-field>
            </div>

            <x-field name="warranty_months" label="Warranty on work, in months" hint="Printed on each invoice. A returning vehicle can then be booked in as a warranty return. Enter 0 for no warranty." class="max-w-sm">
                <input id="warranty_months" name="warranty_months" type="number" min="0" max="60" value="{{ old('warranty_months', $settings['warranty_months']) }}" class="input max-w-32" required>
            </x-field>

            <x-field name="estimate_valid_days" label="Days an estimate stays valid" hint="Counted from the day it is sent. After that the customer is asked to call for an updated price." class="max-w-sm">
                <input id="estimate_valid_days" name="estimate_valid_days" type="number" min="1" max="180" value="{{ old('estimate_valid_days', $settings['estimate_valid_days']) }}" class="input max-w-32" required>
            </x-field>

            <p class="text-sm text-ink-soft">
                Tax settings apply to invoices issued from now on. Invoices already issued keep the tax they were issued with.
            </p>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="reminders">
            <h2 class="text-xl">Reminders</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">When vehicles are due back, how early their owners are told, and whether unpaid invoices are chased.</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="service_interval_months" label="Months until the next service" hint="Set on a vehicle when its job is delivered.">
                    <input id="service_interval_months" name="service_interval_months" type="number" min="1" max="36" value="{{ old('service_interval_months', $settings['service_interval_months']) }}" class="input max-w-32" required>
                </x-field>

                <x-field name="service_reminder_days" label="Remind owners this many days before">
                    <input id="service_reminder_days" name="service_reminder_days" type="number" min="1" max="90" value="{{ old('service_reminder_days', $settings['service_reminder_days']) }}" class="input max-w-32" required>
                </x-field>
            </div>

            <label class="flex items-start gap-2 border-t border-line pt-4">
                <input type="checkbox" name="payment_reminders" value="1" class="mt-1 size-4 accent-petrol" @checked(old('payment_reminders', $settings['payment_reminders']))>
                <span>
                    Email customers about overdue invoices
                    <span class="block text-sm text-ink-soft">Sent each morning to customers with an email address, at most {{ App\Models\Invoice::MAX_REMINDERS }} times per invoice. A reminder can always be sent by hand from the invoice.</span>
                </span>
            </label>

            <x-field name="payment_reminder_days" label="Days after the due date, and between reminders" class="max-w-sm">
                <input id="payment_reminder_days" name="payment_reminder_days" type="number" min="1" max="60" value="{{ old('payment_reminder_days', $settings['payment_reminder_days']) }}" class="input max-w-32" required>
            </x-field>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="booking">
            <h2 class="text-xl">Online booking</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">The public page where customers ask for an appointment.</p>

            <label class="flex items-start gap-2">
                <input type="checkbox" name="booking_enabled" value="1" class="mt-1 size-4 accent-petrol" @checked(old('booking_enabled', $settings['booking_enabled']))>
                <span>
                    Let customers ask for an appointment online
                    <span class="block text-sm text-ink-soft">
                        Share this address on your website and social pages:
                        <a href="{{ route('booking.create') }}" class="link break-all" target="_blank" rel="noopener">{{ route('booking.create') }}</a>.
                        Nothing is booked until the front desk accepts the request.
                    </span>
                </span>
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="booking_opens" label="First appointment of the day">
                    <input id="booking_opens" name="booking_opens" type="time" step="3600" value="{{ old('booking_opens', $settings['booking_opens']) }}" class="input max-w-40" required>
                </x-field>

                <x-field name="booking_closes" label="Closing time" hint="The last slot offered starts an hour before this.">
                    <input id="booking_closes" name="booking_closes" type="time" step="3600" value="{{ old('booking_closes', $settings['booking_closes']) }}" class="input max-w-40" required>
                </x-field>
            </div>

            <fieldset>
                <legend class="field-label">Days the garage is closed</legend>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    @php
                        // After a failed save the days come back as "0,6", not as a list.
                        $closedDays = old('booking_closed_days', App\Support\BookingHours::closedDays());
                        $closedDays = array_map('intval', is_array($closedDays) ? $closedDays : array_filter(explode(',', (string) $closedDays), 'strlen'));
                    @endphp
                    @foreach (App\Support\BookingHours::DAYS as $number => $day)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="booking_closed_days[]" value="{{ $number }}" class="size-4 accent-petrol"
                                   @checked(in_array($number, $closedDays, true))>
                            {{ $day }}
                        </label>
                    @endforeach
                </div>
                @error('booking_closed_days')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="border-t border-line pt-4">
                <h3 class="font-medium">Customer portal</h3>
                <label class="mt-2 flex items-start gap-2">
                    <input type="checkbox" name="portal_enabled" value="1" class="mt-1 size-4 accent-petrol" @checked(old('portal_enabled', $settings['portal_enabled']))>
                    <span>
                        Let customers sign in to their own page
                        <span class="block text-sm text-ink-soft">
                            They enter the email address you hold for them at
                            <a href="{{ route('portal.sign-in') }}" class="link break-all" target="_blank" rel="noopener">{{ route('portal.sign-in') }}</a>
                            and get a one-time link, with no password. They see their vehicles, estimates, invoices and appointments, and can send a complaint. Customers with no email address on record cannot sign in.
                        </span>
                    </span>
                </label>
            </div>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="messages">
            <h2 class="text-xl">Messages to customers</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">Texts sent automatically as a vehicle moves through the workshop.</p>

            <x-field name="customer_updates" label="Automatic text updates" hint="Sent when a vehicle is checked in, when its estimate is ready and when it is ready for pickup.">
                <select id="customer_updates" name="customer_updates" class="input max-w-xs">
                    @foreach ($channels as $value => $label)
                        <option value="{{ $value }}" @selected(old('customer_updates', $settings['customer_updates']) === $value)>
                            {{ $label }}{{ $value !== 'off' && ! $messenger->supports($value) ? ' (not set up yet)' : '' }}
                        </option>
                    @endforeach
                </select>
            </x-field>

            @if (! $messenger->supports('sms') && ! $messenger->supports('whatsapp'))
                <p class="text-sm text-ink-soft">
                    Texts are sent through a Twilio account, which has to be connected on the server first. Until then nothing is sent, whatever is chosen here.
                </p>
            @endif

            <x-field name="review_url" label="Review link" hint="For example your Google review link. When filled in, customers are asked for a review the day after their vehicle is delivered.">
                <input id="review_url" name="review_url" type="url" value="{{ old('review_url', $settings['review_url']) }}" class="input" placeholder="https://">
            </x-field>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="checklists">
            <h2 class="text-xl">Workshop</h2>
            <p class="-mt-2 text-[0.9375rem] text-ink-soft">How much work a day can hold, and the points technicians work through on every vehicle.</p>

            <x-field name="workday_hours" label="Hours a technician works in a day" hint="The planner multiplies this by the number of active technicians to get each day's capacity. Days the garage is closed, set under Online booking, have none." class="max-w-md">
                <input id="workday_hours" name="workday_hours" type="number" step="0.5" min="1" max="24" value="{{ old('workday_hours', $settings['workday_hours']) }}" class="input max-w-32" required>
            </x-field>

            <x-field name="inspection_items" label="Vehicle inspection" hint="One point per line. Technicians rate each one good, needs attention or critical. Changes apply to inspections started from now on.">
                <textarea id="inspection_items" name="inspection_items" rows="10" class="input">{{ old('inspection_items', $settings['inspection_items']) }}</textarea>
            </x-field>

            <x-field name="quality_items" label="Quality check before handover" hint="One point per line.">
                <textarea id="quality_items" name="quality_items" rows="6" class="input">{{ old('quality_items', $settings['quality_items']) }}</textarea>
            </x-field>

            <label class="flex items-start gap-2">
                <input type="checkbox" name="require_quality_check" value="1" class="mt-1 size-4 accent-petrol" @checked(old('require_quality_check', $settings['require_quality_check']))>
                <span>
                    A job must pass the quality check before it can be marked ready
                    <span class="block text-sm text-ink-soft">Turn off to let staff move jobs straight to Ready for pickup.</span>
                </span>
            </label>
        </section>

        <section class="sheet jump-target space-y-4 p-5" id="assistant">
            <h2 class="text-xl">Assistant</h2>
            <p class="-mt-2 max-w-[65ch] text-[0.9375rem] text-ink-soft">
                Suggests work from a customer's complaint, drafts a plain-words explanation of an estimate, and drafts replies to complaints. Staff read and approve everything it writes.
            </p>

            <x-field name="ai_provider" label="Provider" class="max-w-md">
                <select id="ai_provider" name="ai_provider" class="input">
                    <option value="off">Off</option>
                    @foreach ($aiProviders as $key => $provider)
                        <option value="{{ $key }}" @selected(old('ai_provider', $settings['ai_provider']) === $key)>{{ $provider['label'] }}</option>
                    @endforeach
                </select>
            </x-field>

            <x-field name="ai_model" label="Model name (optional)" hint="Leave empty for the provider's usual model where it has one: Claude Opus 5.6 for Anthropic, deepseek-chat for DeepSeek. OpenAI and other services need a name." class="max-w-md">
                <input id="ai_model" name="ai_model" type="text" value="{{ old('ai_model', $settings['ai_model']) }}" class="input" maxlength="100" autocomplete="off">
            </x-field>

            @if ($settings['ai_provider'] !== 'off')
                <p class="text-[0.9375rem]">
                    <span @class(['connection', 'is-on' => $aiMissing === null])>{{ $aiMissing === null ? $aiProviders[$settings['ai_provider']]['label'].' is ready' : 'Not ready: '.$aiMissing }}</span>
                    <span class="block text-sm text-ink-soft">
                        {{ $aiProviders[$settings['ai_provider']]['hint'] }}
                        @if ($aiUsage->requests > 0)
                            Used {{ number_format($aiUsage->requests) }} {{ Str::plural('time', $aiUsage->requests) }} this month: {{ number_format($aiUsage->input) }} tokens in, {{ number_format($aiUsage->output) }} out.
                        @endif
                    </span>
                </p>
            @endif

            <p class="max-w-[65ch] text-sm text-ink-soft">
                The provider charges for each use. It is sent what the customer reported, the diagnosis, inspection notes, the vehicle and the estimate, exactly as typed, so anything personal written in those reaches it. The name, phone and email on the customer's record are not sent. Keys are set on the server, not here.
            </p>
        </section>

        <section class="sheet jump-target p-5" id="connections">
            <h2 class="text-xl">Connections</h2>
            <p class="mt-1 text-[0.9375rem] text-ink-soft">
                Outside services the garage can use. Their keys are kept in the server's configuration, not here, so they are set up by whoever installed the system.
            </p>

            <dl class="mt-4 divide-y divide-line border-t border-line">
                <div class="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
                    <dt class="font-medium">Email</dt>
                    <dd>
                        <span @class(['connection', 'is-on' => $connections['email']])>{{ $connections['email'] ? 'Sending through '.$connections['email_host'] : 'Not sending: emails are only written to the log' }}</span>
                        <span class="block text-sm text-ink-soft">Estimates, invoices, booking confirmations and reminders.</span>
                    </dd>
                </div>
                <div class="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
                    <dt class="font-medium">Card payments</dt>
                    <dd>
                        <span @class(['connection', 'is-on' => $connections['stripe']])>{{ $connections['stripe'] ? 'Stripe is connected' : 'Not connected' }}</span>
                        <span class="block text-sm text-ink-soft">{{ $connections['stripe'] ? 'Customers can pay invoices by card from their invoice link.' : 'Customers see their invoice online but pay at the garage.' }}</span>
                    </dd>
                </div>
                <div class="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
                    <dt class="font-medium">Text messages</dt>
                    <dd>
                        <span @class(['connection', 'is-on' => $connections['sms'] || $connections['whatsapp']])>
                            {{ match (true) {
                                $connections['sms'] && $connections['whatsapp'] => 'Twilio is connected for SMS and WhatsApp',
                                $connections['sms'] => 'Twilio is connected for SMS',
                                $connections['whatsapp'] => 'Twilio is connected for WhatsApp',
                                default => 'Not connected',
                            } }}
                        </span>
                        <span class="block text-sm text-ink-soft">Needed before automatic text updates can be switched on above.</span>
                    </dd>
                </div>
            </dl>
        </section>

        <div class="save-bar no-print">
            <button class="btn btn-primary px-5">Save settings</button>
            <span class="text-sm text-ink-soft">Saves every tab at once.</span>
            <span class="text-sm font-medium" data-unsaved-notice hidden>You have changes that are not saved yet.</span>
        </div>
    </form>
    </div>
</x-layout.app>
