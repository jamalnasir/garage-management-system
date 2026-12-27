<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Support\Backup;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GoLiveTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = [
        'name' => 'Garage', 'timezone' => 'UTC', 'currency' => 'USD', 'invoice_title' => 'Invoice', 'tax_label' => 'Tax', 'tax_rate' => '0',
        'service_interval_months' => '6', 'warranty_months' => '6', 'estimate_valid_days' => '14', 'payment_reminder_days' => '7',
        'service_reminder_days' => '14', 'workday_hours' => '8', 'booking_opens' => '08:00', 'booking_closes' => '17:00', 'customer_updates' => 'off',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Never the real backups folder.
        config(['garage.backup_path' => storage_path('framework/testing/backups')]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Backup::directory());

        parent::tearDown();
    }

    public function test_a_storekeeper_sees_the_stores_and_nothing_else(): void
    {
        $storekeeper = User::factory()->create(['role' => 'storekeeper']);
        $part = Part::factory()->stocked(5)->create();

        $this->actingAs($storekeeper)->get('/')->assertRedirect('/parts');
        $this->actingAs($storekeeper)->get('/parts')->assertOk()->assertSee('Stock')->assertDontSee('Customers');
        $this->actingAs($storekeeper)->get('/purchases')->assertOk();
        $this->actingAs($storekeeper)->get('/suppliers')->assertOk();
        $this->actingAs($storekeeper)->get('/stock-count')->assertOk();

        $this->actingAs($storekeeper)->get('/customers')->assertForbidden();
        $this->actingAs($storekeeper)->get('/invoices')->assertForbidden();
        $this->actingAs($storekeeper)->get('/reports')->assertForbidden();
        $this->actingAs($storekeeper)->get('/job-cards/create')->assertForbidden();

        // They hand parts out to any job, without being assigned to it.
        $item = JobCardItem::factory()->part()->approved()->create(['part_id' => $part->id, 'quantity' => 2]);

        $this->actingAs($storekeeper)->post("/items/{$item->id}/issue")->assertRedirect();
        $this->assertSame(3.0, (float) $part->refresh()->on_hand);

        // A technician still cannot reach the stores.
        $this->actingAs(User::factory()->technician()->create())->get('/parts')->assertForbidden();
    }

    public function test_an_advisor_sees_reports_only_when_the_owner_allows_it(): void
    {
        $owner = User::factory()->owner()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/reports')->assertForbidden();
        $this->actingAs($advisor)->get('/')->assertOk()->assertDontSee('Sales, profit and tax');

        $this->actingAs($owner)
            ->put("/staff/{$advisor->id}", ['name' => $advisor->name, 'email' => $advisor->email, 'role' => 'advisor', 'is_active' => '1', 'can_view_reports' => '1'])
            ->assertSessionHasNoErrors();

        $advisor->refresh();

        $this->actingAs($advisor)->get('/reports')->assertOk();
        $this->actingAs($advisor)->get('/reports/tax')->assertOk();
        $this->actingAs($advisor)->get('/reports/export/sales')->assertOk();
        $this->actingAs($advisor)->get('/')->assertSee('Sales, profit and tax');

        // Still not an owner.
        $this->actingAs($advisor)->get('/settings')->assertForbidden();
        $this->actingAs($advisor)->get('/audit-log')->assertForbidden();

        // The tick means nothing on a technician.
        $technician = User::factory()->technician()->create();
        $this->actingAs($owner)
            ->put("/staff/{$technician->id}", ['name' => $technician->name, 'email' => $technician->email, 'role' => 'technician', 'is_active' => '1', 'can_view_reports' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($technician->refresh()->can_view_reports);
    }

    public function test_changes_to_money_prices_and_settings_are_logged_with_who_made_them(): void
    {
        $owner = User::factory()->owner()->create(['name' => 'Sam Rivera']);
        $service = Service::factory()->create(['name' => 'Oil change', 'price' => 4000]);

        AuditLog::query()->delete();

        $this->actingAs($owner)
            ->put("/services/{$service->id}", ['name' => 'Oil change', 'price' => '45.00', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $entry = AuditLog::sole();

        $this->assertSame('Sam Rivera', $entry->user_name);
        $this->assertSame('updated', $entry->action);
        $this->assertSame('Service: Oil change', $entry->label);
        $this->assertSame([4000, 4500], $entry->changes['price']);

        // A payment taken and then removed leaves both on record.
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 10000]);
        $invoice = Invoice::issueFor($jobCard);

        $this->actingAs($owner)->post("/invoices/{$invoice->number}/payments", ['amount' => '100', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->delete('/payments/'.$invoice->payments()->sole()->id)->assertRedirect();

        $this->assertSame(['created', 'deleted'], AuditLog::query()->where('subject_type', 'Payment')->orderBy('id')->pluck('action')->all());

        $this->actingAs($owner)->put('/settings', [...self::SETTINGS, 'tax_rate' => '5'])->assertSessionHasNoErrors();

        $settings = AuditLog::query()->where('subject_type', 'Settings')->latest('id')->first();
        $this->assertSame('5', (string) $settings->changes['tax_rate'][1]);

        // Saving the same settings again records nothing.
        $count = AuditLog::count();
        $this->actingAs($owner)->put('/settings', [...self::SETTINGS, 'tax_rate' => '5'])->assertSessionHasNoErrors();
        $this->assertSame($count, AuditLog::count());

        $this->actingAs($owner)
            ->get('/audit-log')
            ->assertOk()
            ->assertSee('Service: Oil change')
            ->assertSee('$40.00 to $45.00')
            ->assertSee('Removed');

        $this->actingAs($owner)->get('/audit-log?type=Payment')->assertOk()->assertDontSee('Service: Oil change');
        $this->actingAs(User::factory()->create())->get('/audit-log')->assertForbidden();
    }

    public function test_passwords_never_appear_in_the_log(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->put('/account/password', ['current_password' => 'password', 'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'])
            ->assertSessionHasNoErrors();

        $entry = AuditLog::query()->where('subject_type', 'User')->latest('id')->first();

        $this->assertSame(['(hidden)', '(changed)'], $entry->changes['password']);
        $this->assertStringNotContainsString('a-new-long-password', json_encode($entry->changes));
    }

    public function test_two_step_sign_in_is_turned_on_with_a_code_from_the_app(): void
    {
        $user = User::factory()->create()->fresh();

        $this->actingAs($user)->get('/account/two-step')->assertOk()->assertSee('Turn on two-step sign-in')->assertSee('<svg', false);

        $secret = session('two_step.pending_secret');
        $this->assertSame(20, strlen($secret));

        $this->actingAs($user)->post('/account/two-step', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->refresh()->hasTwoStep());

        $response = $this->actingAs($user)->post('/account/two-step', ['code' => Totp::code($secret)]);
        $response->assertRedirect('/account/two-step')->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8);

        $user->refresh();

        $this->assertTrue($user->hasTwoStep());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'));

        $this->actingAs($user)->get('/account/two-step')->assertOk()->assertSee('Two-step sign-in is on');
    }

    public function test_signing_in_with_two_step_needs_the_code_as_well_as_the_password(): void
    {
        $secret = Totp::secret();
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => ['abcde-fghij', 'klmno-pqrst'], 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/login/code');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');

        $this->get('/login/code')->assertOk()->assertSee('six-digit code');
        $this->post('/login/code', ['code' => '123'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/login/code', ['code' => Totp::code($secret)])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => ['abcde-fghij', 'klmno-pqrst'], 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/login/code', ['code' => 'ABCDE-FGHIJ'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['klmno-pqrst'], $user->refresh()->two_factor_recovery_codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/login/code', ['code' => 'abcde-fghij'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_page_cannot_be_reached_without_the_password_first(): void
    {
        $this->get('/login/code')->assertRedirect('/login');
        $this->post('/login/code', ['code' => '123456'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_two_step_is_turned_off_with_the_password_or_reset_by_the_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $user = User::factory()->create();
        $on = fn () => $user->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => ['a'], 'two_factor_confirmed_at' => now()])->save();

        $on();
        $this->actingAs($user)->delete('/account/two-step', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue($user->refresh()->hasTwoStep());

        $this->actingAs($user)->delete('/account/two-step', ['current_password' => 'password'])->assertRedirect('/account/two-step');
        $this->assertFalse($user->refresh()->hasTwoStep());

        $on();
        $this->actingAs(User::factory()->create())->post("/staff/{$user->id}/two-step/reset")->assertForbidden();
        $this->actingAs($owner)->get("/staff/{$user->id}/edit")->assertOk()->assertSee('Two-step sign-in is on');
        $this->actingAs($owner)->post("/staff/{$user->id}/two-step/reset")->assertRedirect();
        $this->assertFalse($user->refresh()->hasTwoStep());
    }

    public function test_codes_follow_the_published_standard(): void
    {
        // RFC 6238, appendix B: the secret "12345678901234567890".
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertSame('081804', Totp::code($secret, 1111111109));
        $this->assertSame('005924', Totp::code($secret, 1234567890));

        $this->travelTo('2027-03-10 09:00:10');
        $this->assertTrue(Totp::verify($secret, Totp::code($secret, now()->getTimestamp() - 30)));
        $this->assertFalse(Totp::verify($secret, Totp::code($secret, now()->getTimestamp() - 90)));
    }

    public function test_a_backup_holds_every_table_and_can_be_downloaded_by_the_owner(): void
    {
        $owner = User::factory()->owner()->create();
        Customer::factory()->create(['name' => "Seán O'Brien"]);

        $this->actingAs($owner)->get('/backups')->assertOk()->assertSee('No backups yet');
        $this->actingAs($owner)->post('/backups')->assertRedirect('/backups');

        $backup = Backup::all()->firstWhere('kind', 'Database');
        $sql = gzdecode(File::get(Backup::path($backup['name'])));

        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('"customers"', $sql);
        $this->assertStringContainsString("Seán O''Brien", $sql);

        $this->actingAs($owner)->get('/backups')->assertOk()->assertSee($backup['name']);
        $this->actingAs($owner)->get("/backups/{$backup['name']}")->assertOk()->assertDownload($backup['name']);

        // Only files this system made can be fetched.
        $this->actingAs($owner)->get('/backups/..%2F..%2F.env')->assertNotFound();
        $this->actingAs($owner)->get('/backups/garage-2020-01-01-000000-database.sql.gz')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/backups')->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/backups/{$backup['name']}")->assertForbidden();
    }

    public function test_old_backups_are_cleared_out(): void
    {
        config(['garage.backup_keep_days' => 14]);

        File::ensureDirectoryExists(Backup::directory());
        $old = Backup::directory().'/garage-2020-01-01-020000-database.sql.gz';
        File::put($old, 'old');
        touch($old, now()->subDays(20)->getTimestamp());

        $this->artisan('garage:backup')->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertSame(1, Backup::all()->where('kind', 'Database')->count());
    }
}
