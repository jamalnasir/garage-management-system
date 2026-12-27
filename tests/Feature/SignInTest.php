<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_staff_can_sign_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'not-the-password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_deactivated_account_cannot_sign_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deactivating_an_account_ends_its_session(): void
    {
        $user = User::factory()->create()->fresh();

        $this->actingAs($user)->get('/')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_staff_can_change_their_own_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'password',
                'password' => 'a-better-password',
                'password_confirmation' => 'a-better-password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(auth()->validate(['email' => $user->email, 'password' => 'a-better-password']));
    }

    public function test_the_sign_in_page_lists_the_demo_accounts_but_never_on_a_live_site(): void
    {
        User::factory()->owner()->create(['email' => 'owner@garage.test']);
        User::factory()->create(['email' => 'someone@example.com']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Demo accounts')
            ->assertSee('owner@garage.test')
            ->assertDontSee('someone@example.com');

        $this->app['env'] = 'production';

        $this->get('/login')->assertOk()->assertDontSee('Demo accounts');
    }
}
