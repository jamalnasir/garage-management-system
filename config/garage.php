<?php

return [

    /*
     * These are the starting values. Most of them can be changed by the
     * owner on the Settings page, and what is saved there wins.
     */
    'name' => env('GARAGE_NAME', env('APP_NAME', 'Garage')),
    'address' => env('GARAGE_ADDRESS'),
    'logo_path' => null,
    'phone' => env('GARAGE_PHONE'),

    'job_prefix' => env('GARAGE_JOB_PREFIX', 'JC'),
    'invoice_prefix' => env('GARAGE_INVOICE_PREFIX', 'INV'),
    'credit_note_prefix' => env('GARAGE_CREDIT_NOTE_PREFIX', 'CN'),
    'purchase_order_prefix' => env('GARAGE_PURCHASE_ORDER_PREFIX', 'PO'),
    'contract_prefix' => env('GARAGE_CONTRACT_PREFIX', 'MC'),

    /*
     * Nightly backups older than this many days are deleted.
     */
    /*
     * Addresses of the reverse proxy in front of the application, separated
     * by commas, or * to trust whichever one forwards the request.
     */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'backup_path' => env('GARAGE_BACKUP_PATH'),
    'backup_keep_days' => (int) env('GARAGE_BACKUP_KEEP_DAYS', 14),

    /*
     * Amounts are stored in the currency's minor unit (cents, paisa, fils).
     * The tax rate is a percentage and is copied onto each invoice when it
     * is issued, so changing it later does not alter old invoices.
     */
    'currency' => env('GARAGE_CURRENCY', 'USD'),
    'tax_label' => env('GARAGE_TAX_LABEL', 'Tax'),
    'tax_rate' => (float) env('GARAGE_TAX_RATE', 0),
    'tax_number' => env('GARAGE_TAX_NUMBER'),
    'tax_inclusive' => (bool) env('GARAGE_TAX_INCLUSIVE', false),
    'invoice_title' => env('GARAGE_INVOICE_TITLE', 'Invoice'),
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    /*
     * How long the prices on an estimate hold after it is sent. The
     * customer cannot approve it online once this has passed.
     */
    'estimate_valid_days' => (int) env('GARAGE_ESTIMATE_VALID_DAYS', 14),

    /*
     * A delivered vehicle is due back after this many months unless the
     * front desk sets another date. The owner is reminded this many days
     * before the due date.
     */
    'warranty_months' => (int) env('GARAGE_WARRANTY_MONTHS', 6),
    'service_interval_months' => (int) env('GARAGE_SERVICE_INTERVAL_MONTHS', 6),
    'service_reminder_days' => (int) env('GARAGE_SERVICE_REMINDER_DAYS', 14),

    /*
     * Overdue invoices: when on, the customer is emailed this many days
     * after the due date and again at the same interval, three times at most.
     */
    'payment_reminders' => false,
    'payment_reminder_days' => 7,

    /*
     * Hours one technician works in a day. Workshop capacity for a day is
     * this times the number of active technicians.
     */
    'workday_hours' => 8,

    /*
     * Used to turn local numbers such as 0300 1234567 into the international
     * form WhatsApp links need. Digits only, for example 92 or 44.
     */
    'phone_country_code' => env('GARAGE_PHONE_COUNTRY_CODE'),

    /*
     * Checklists, one point per line. An inspection copies the first list
     * when it starts; the second is ticked off before a job is marked ready.
     */
    'inspection_items' => implode("\n", [
        'Engine oil level and condition',
        'Coolant level and leaks',
        'Brake fluid',
        'Front brake pads and discs',
        'Rear brake pads or shoes',
        'Tyre tread and pressure, including spare',
        'Battery and charging',
        'Drive belts and hoses',
        'Air filter',
        'Suspension and steering',
        'Exhaust system',
        'Lights and indicators',
        'Wipers and washer fluid',
        'Air conditioning',
    ]),

    'quality_items' => implode("\n", [
        'All approved work is finished',
        'Road test done, no new noises or warning lights',
        'Fluid levels correct, no leaks',
        'Wheel nuts tightened to torque',
        'Tools and old parts removed from the vehicle',
        'Vehicle is clean, with no new marks',
    ]),

    'require_quality_check' => (bool) env('GARAGE_REQUIRE_QUALITY_CHECK', true),

    /*
     * Online booking: customers ask for a time on a public page and the
     * front desk accepts or declines. Closed days are ISO weekday numbers,
     * Monday = 1, separated by commas.
     */
    'booking_enabled' => false,
    'booking_opens' => '08:00',
    'booking_closes' => '17:00',
    'booking_closed_days' => '7',

    /*
     * The customer portal: customers sign in with a link sent to their
     * email and see their own vehicles, estimates, invoices and bookings.
     */
    'portal_enabled' => false,

    /*
     * The assistant: off, or the provider chosen in Settings. The model
     * name is optional where the provider has a usual one.
     */
    'ai_provider' => 'off',
    'ai_model' => null,

    /*
     * Automatic messages to customers: off, sms or whatsapp. Needs the
     * Twilio details in config/services.php.
     */
    'customer_updates' => 'off',

    /*
     * Where customers leave a review, such as the garage's Google review
     * link. When set, customers are asked the day after delivery.
     */
    'review_url' => null,

];
