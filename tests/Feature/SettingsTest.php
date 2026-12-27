<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\GarageSettings;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_change_settings(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings')->assertForbidden();
        $this->actingAs(User::factory()->create())->put('/settings', $this->valid())->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get('/settings')->assertOk();
    }

    public function test_saved_settings_replace_the_defaults(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->put('/settings', $this->valid([
                'name' => 'Harbour Road Motors',
                'currency' => 'AED',
                'tax_label' => 'VAT',
                'tax_rate' => '5',
                'tax_inclusive' => '1',
                'tax_number' => '100123456700003',
                'invoice_title' => 'Tax invoice',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Harbour Road Motors', config('garage.name'));
        $this->assertSame(5.0, config('garage.tax_rate'));
        $this->assertTrue(config('garage.tax_inclusive'));
        $this->assertStringContainsString('AED', Money::format(1000));

        $this->actingAs(User::factory()->owner()->create())
            ->get('/settings')
            ->assertOk()
            ->assertSee('Harbour Road Motors');
    }

    public function test_settings_are_applied_on_the_next_request(): void
    {
        Setting::create(['key' => 'name', 'value' => 'Corner Garage']);
        Setting::create(['key' => 'tax_rate', 'value' => '7.5']);
        Setting::create(['key' => 'tax_inclusive', 'value' => '0']);

        GarageSettings::apply();

        $this->assertSame('Corner Garage', config('garage.name'));
        $this->assertSame(7.5, config('garage.tax_rate'));
        $this->assertFalse(config('garage.tax_inclusive'));
    }

    public function test_an_unticked_box_turns_tax_inclusive_pricing_off(): void
    {
        Setting::create(['key' => 'tax_inclusive', 'value' => '1']);

        $this->actingAs(User::factory()->owner()->create())
            ->put('/settings', $this->valid())
            ->assertSessionHasNoErrors();

        $this->assertFalse(config('garage.tax_inclusive'));
    }

    public function test_unknown_currencies_and_time_zones_are_rejected(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->put('/settings', $this->valid(['currency' => 'ZZZ', 'timezone' => 'Mars/Olympus', 'tax_rate' => '140']))
            ->assertSessionHasErrors(['currency', 'timezone', 'tax_rate']);

        $this->assertSame(0, Setting::count());
    }

    private function valid(array $overrides = []): array
    {
        return [
            'name' => 'Garage',
            'timezone' => 'UTC',
            'currency' => 'USD',
            'invoice_title' => 'Invoice',
            'tax_label' => 'Tax',
            'tax_rate' => '0',
            'service_interval_months' => '6',
            'warranty_months' => '6',
            'estimate_valid_days' => '14',
            'payment_reminder_days' => '7',
            'service_reminder_days' => '14',
            'workday_hours' => '8',
            'booking_opens' => '08:00',
            'booking_closes' => '17:00',
            'customer_updates' => 'off',
            ...$overrides,
        ];
    }
}
