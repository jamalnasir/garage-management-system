<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_manage_staff(): void
    {
        $this->actingAs(User::factory()->create())->get('/staff')->assertForbidden();
        $this->actingAs(User::factory()->technician()->create())->get('/staff')->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get('/staff')->assertOk();
    }

    public function test_the_owner_can_add_a_technician(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->post('/staff', [
                'name' => 'Karim Aziz',
                'email' => 'karim@example.com',
                'role' => 'technician',
                'is_active' => '1',
                'password' => 'spanner-and-socket',
            ])
            ->assertRedirect(route('staff.index'));

        $technician = User::where('email', 'karim@example.com')->sole();

        $this->assertSame(Role::Technician, $technician->role);
        $this->assertTrue(auth()->validate(['email' => 'karim@example.com', 'password' => 'spanner-and-socket']));
    }

    public function test_editing_without_a_password_keeps_the_old_one(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs(User::factory()->owner()->create())
            ->put("/staff/{$advisor->id}", [
                'name' => 'Renamed Advisor',
                'email' => $advisor->email,
                'role' => 'advisor',
                'is_active' => '1',
                'password' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed Advisor', $advisor->refresh()->name);
        $this->assertTrue(auth()->validate(['email' => $advisor->email, 'password' => 'password']));
    }

    public function test_the_last_active_owner_cannot_be_demoted_or_deactivated(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->put("/staff/{$owner->id}", [
                'name' => $owner->name,
                'email' => $owner->email,
                'role' => 'advisor',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($owner)
            ->put("/staff/{$owner->id}", [
                'name' => $owner->name,
                'email' => $owner->email,
                'role' => 'owner',
            ])
            ->assertSessionHasErrors('role');

        $this->assertTrue($owner->refresh()->isOwner());
        $this->assertTrue($owner->is_active);
    }

    public function test_an_owner_can_step_down_when_another_owner_exists(): void
    {
        $owner = User::factory()->owner()->create();
        User::factory()->owner()->create();

        $this->actingAs($owner)
            ->put("/staff/{$owner->id}", [
                'name' => $owner->name,
                'email' => $owner->email,
                'role' => 'advisor',
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(Role::Advisor, $owner->refresh()->role);
    }
}
