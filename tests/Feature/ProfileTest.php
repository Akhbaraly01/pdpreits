<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_can_view_and_update_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@transparency.local',
            'status' => 'active',
        ]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('profile')
                ->where('profile.name', 'Old Name')
                ->where('profile.email', 'old@transparency.local'),
            );

        $this->actingAs($user)->put('/profile', [
            'name' => 'New Name',
            'email' => 'new@transparency.local',
            'phone' => '08030000000',
            'whatsapp_phone' => '08030000000',
        ])->assertRedirect(route('profile'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('new@transparency.local', $user->email);
        $this->assertSame('08030000000', $user->phone);
    }

    public function test_profile_email_must_be_unique(): void
    {
        $user = User::factory()->create(['email' => 'mine@transparency.local', 'status' => 'active']);
        User::factory()->create(['email' => 'taken@transparency.local', 'status' => 'active']);

        $this->actingAs($user)->put('/profile', [
            'name' => 'Mine',
            'email' => 'taken@transparency.local',
        ])->assertSessionHasErrors('email');
    }

    public function test_user_can_change_password_with_current_password(): void
    {
        $user = User::factory()->create(['status' => 'active', 'password' => 'old-password-123']);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect(route('profile'));

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/profile')->assertRedirect('/login');
    }
}
