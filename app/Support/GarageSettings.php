<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Database\QueryException;

/**
 * Settings the owner edits in the application. They are stored in the
 * database and laid over the defaults in config/garage.php on every
 * request, so the rest of the code keeps reading config('garage.*').
 */
class GarageSettings
{
    /**
     * Setting name => how its stored text is turned back into a value.
     */
    private const FIELDS = [
        'name' => 'string',
        'address' => 'string',
        'phone' => 'string',
        'phone_country_code' => 'string',
        'timezone' => 'string',
        'currency' => 'string',
        'invoice_title' => 'string',
        'tax_label' => 'string',
        'tax_rate' => 'float',
        'tax_number' => 'string',
        'tax_inclusive' => 'bool',
        'service_interval_months' => 'int',
        'warranty_months' => 'int',
        'estimate_valid_days' => 'int',
        'payment_reminders' => 'bool',
        'payment_reminder_days' => 'int',
        'service_reminder_days' => 'int',
        'workday_hours' => 'float',
        'inspection_items' => 'string',
        'quality_items' => 'string',
        'require_quality_check' => 'bool',
        'logo_path' => 'string',
        'booking_enabled' => 'bool',
        'portal_enabled' => 'bool',
        'ai_provider' => 'string',
        'ai_model' => 'string',
        'booking_opens' => 'string',
        'booking_closes' => 'string',
        'booking_closed_days' => 'string',
        'customer_updates' => 'string',
        'review_url' => 'string',
    ];

    public static function apply(): void
    {
        try {
            $stored = Setting::query()->pluck('value', 'key');
        } catch (QueryException) {
            // The table does not exist until the first migration has run.
            return;
        }

        foreach (self::FIELDS as $key => $type) {
            if (! $stored->has($key)) {
                continue;
            }

            config(["garage.{$key}" => match ($type) {
                'float' => (float) $stored[$key],
                'int' => (int) $stored[$key],
                'bool' => (bool) $stored[$key],
                default => $stored[$key],
            }]);
        }

        self::useTimezone(config('garage.timezone'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function save(array $values): void
    {
        $changes = [];

        foreach (array_intersect_key($values, self::FIELDS) as $key => $value) {
            $stored = is_bool($value) ? (int) $value : $value;
            $before = config("garage.{$key}");

            // Compared as text, the way they are stored, so 5 and "5" are the same.
            if ((string) (is_bool($before) ? (int) $before : $before) !== (string) $stored) {
                $changes[$key] = [is_bool($before) ? (int) $before : $before, $stored];
            }

            Setting::updateOrCreate(['key' => $key], ['value' => $stored]);
        }

        if ($changes !== []) {
            AuditLog::record(AuditLog::UPDATED, 'Settings', null, 'Settings', $changes);
        }

        self::apply();
    }

    private static function useTimezone(?string $timezone): void
    {
        if (filled($timezone) && $timezone !== config('app.timezone')) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }
    }
}
