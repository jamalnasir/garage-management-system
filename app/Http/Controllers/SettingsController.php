<?php

namespace App\Http\Controllers;

use App\Ai\Providers;
use App\Messaging\CustomerUpdates;
use App\Messaging\TextMessenger;
use App\Models\AiUsage;
use App\Payments\PaymentGateway;
use App\Support\GarageSettings;
use App\Support\Logo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;
use ResourceBundle;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.edit', [
            'settings' => config('garage'),
            'timezones' => timezone_identifiers_list(),
            'currencies' => $this->currencies(),
            'channels' => CustomerUpdates::CHANNELS,
            'messenger' => app(TextMessenger::class),
            'aiProviders' => Providers::all(),
            'aiMissing' => Providers::chosen() ? Providers::missing() : null,
            'aiUsage' => AiUsage::query()->where('created_at', '>=', now()->startOfMonth())
                ->selectRaw('count(*) as requests, coalesce(sum(input_tokens), 0) as input, coalesce(sum(output_tokens), 0) as output')
                ->first(),
            'connections' => [
                'email' => ! in_array(config('mail.default'), ['log', 'array'], true),
                'email_host' => config('mail.mailers.'.config('mail.default').'.host') ?? config('mail.default'),
                'stripe' => app(PaymentGateway::class)->isConfigured(),
                'sms' => app(TextMessenger::class)->supports('sms'),
                'whatsapp' => app(TextMessenger::class)->supports('whatsapp'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'tax_inclusive' => $request->boolean('tax_inclusive'),
            'require_quality_check' => $request->boolean('require_quality_check'),
            'booking_enabled' => $request->boolean('booking_enabled'),
            'portal_enabled' => $request->boolean('portal_enabled'),
            'ai_provider' => $request->input('ai_provider', 'off'),
            'payment_reminders' => $request->boolean('payment_reminders'),
            'booking_closed_days' => implode(',', array_map('intval', (array) $request->input('booking_closed_days', []))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'phone_country_code' => ['nullable', 'digits_between:1,4'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'currency' => ['required', Rule::in(array_keys($this->currencies()))],
            'invoice_title' => ['required', 'string', 'max:40'],
            'tax_label' => ['required', 'string', 'max:30'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:40'],
            'tax_inclusive' => ['boolean'],
            'service_interval_months' => ['required', 'integer', 'min:1', 'max:36'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:60'],
            'estimate_valid_days' => ['required', 'integer', 'min:1', 'max:180'],
            'payment_reminders' => ['boolean'],
            'payment_reminder_days' => ['required', 'integer', 'min:1', 'max:60'],
            'service_reminder_days' => ['required', 'integer', 'min:1', 'max:90'],
            'workday_hours' => ['required', 'numeric', 'min:1', 'max:24'],
            'inspection_items' => ['nullable', 'string', 'max:4000'],
            'quality_items' => ['nullable', 'string', 'max:4000'],
            'require_quality_check' => ['boolean'],
            'booking_enabled' => ['boolean'],
            'portal_enabled' => ['boolean'],
            'ai_provider' => ['required', Rule::in(['off', ...array_keys(Providers::all())])],
            'ai_model' => ['nullable', 'string', 'max:100'],
            'booking_opens' => ['required', 'date_format:H:i'],
            'booking_closes' => ['required', 'date_format:H:i', 'after:booking_opens'],
            'booking_closed_days' => ['nullable', 'regex:/^[1-7](,[1-7])*$/'],
            'customer_updates' => ['required', Rule::in(array_keys(CustomerUpdates::CHANNELS))],
            'review_url' => ['nullable', 'url', 'max:500'],
            'logo' => ['nullable', File::types(['png', 'jpg', 'jpeg'])->max('1mb')],
            'remove_logo' => ['nullable', 'boolean'],
        ], attributes: [
            'name' => 'garage name',
            'phone_country_code' => 'country calling code',
            'tax_label' => 'tax name',
            'tax_number' => 'tax registration number',
            'service_interval_months' => 'service interval',
            'warranty_months' => 'warranty period',
            'estimate_valid_days' => 'estimate validity',
            'payment_reminder_days' => 'days between payment reminders',
            'service_reminder_days' => 'reminder lead time',
            'workday_hours' => 'working hours in a day',
            'ai_provider' => 'assistant provider',
            'ai_model' => 'model name',
            'inspection_items' => 'inspection checklist',
            'quality_items' => 'quality checklist',
            'booking_opens' => 'opening time',
            'booking_closes' => 'closing time',
            'review_url' => 'review link',
        ]);

        GarageSettings::save(Arr::except($validated, ['logo', 'remove_logo']));

        if ($request->hasFile('logo')) {
            Logo::replace($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            Logo::remove();
        }

        return redirect()->route('settings.edit')->with('status', 'Settings saved.');
    }

    /**
     * Public on purpose: the logo appears on the sign-in page and on pages
     * customers open from an email.
     */
    public function logo(): StreamedResponse
    {
        abort_unless(Logo::exists(), 404);

        return Storage::disk('local')->response(config('garage.logo_path'), headers: [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * ISO currency codes with their names, as known to the server's ICU data.
     *
     * @return array<string, string>
     */
    private function currencies(): array
    {
        $names = ResourceBundle::create('en', 'ICUDATA-curr')?->get('Currencies');
        $currencies = [];

        foreach ($names ?? [] as $code => $details) {
            if (preg_match('/^[A-Z]{3}$/', (string) $code) && ! str_starts_with($code, 'X')) {
                $currencies[$code] = $details[1] ?? $code;
            }
        }

        asort($currencies);

        return $currencies ?: ['USD' => 'US Dollar'];
    }
}
