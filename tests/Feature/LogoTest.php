<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\JobCardItem;
use App\Models\User;
use App\Support\Logo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LogoTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = [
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
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_owner_can_upload_replace_and_remove_the_logo(): void
    {
        $owner = User::factory()->owner()->create();

        $this->get('/logo')->assertNotFound();

        $this->actingAs($owner)
            ->put('/settings', [...self::SETTINGS, 'logo' => UploadedFile::fake()->image('logo.png', 300, 120)])
            ->assertSessionHasNoErrors();

        $first = config('garage.logo_path');

        $this->assertTrue(Logo::exists());
        Storage::disk('local')->assertExists($first);
        $this->assertStringStartsWith('data:image/png;base64,', Logo::dataUri());

        $this->actingAs($owner)->get('/settings')->assertOk()->assertSee('Remove the logo');

        $this->actingAs($owner)
            ->put('/settings', [...self::SETTINGS, 'logo' => UploadedFile::fake()->image('new.jpg', 300, 120)])
            ->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($first);
        $this->assertStringStartsWith('data:image/jpeg;base64,', Logo::dataUri());

        $this->actingAs($owner)->put('/settings', [...self::SETTINGS, 'remove_logo' => '1'])->assertSessionHasNoErrors();

        $this->assertFalse(Logo::exists());
        $this->assertNull(Logo::url());
    }

    public function test_the_logo_is_public_and_appears_on_the_sign_in_page_and_the_invoice_pdf(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->put('/settings', [...self::SETTINGS, 'logo' => UploadedFile::fake()->image('logo.png', 300, 120)]);

        auth()->logout();

        $this->get('/logo')->assertOk()->assertHeader('content-type', 'image/png');
        $this->get('/login')->assertOk()->assertSee('/logo?v=');

        $invoice = Invoice::issueFor(JobCardItem::factory()->labour()->approved()->create()->jobCard);

        $this->view('pdf.invoice', ['invoice' => $invoice->load(['customer', 'jobCard.vehicle', 'items', 'payments', 'creditNotes'])])
            ->assertSee('data:image/png;base64,', escape: false);

        $this->actingAs(User::factory()->create())
            ->get("/invoices/{$invoice->number}/pdf")
            ->assertOk();
    }

    public function test_only_small_png_or_jpeg_files_are_accepted(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->put('/settings', [...self::SETTINGS, 'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('logo');

        $this->actingAs($owner)
            ->put('/settings', [...self::SETTINGS, 'logo' => UploadedFile::fake()->image('huge.png')->size(2048)])
            ->assertSessionHasErrors('logo');

        $this->assertFalse(Logo::exists());
    }
}
