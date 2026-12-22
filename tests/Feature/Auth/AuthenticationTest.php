<?php

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('login');
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    }

    public function test_active_user_can_authenticate(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'admin@example.test',
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'password',
        ]);

        // Login lands on the role's configured console landing
        // (config/workspace.php: admin -> /admin/dashboard).
        $response->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->assertNotNull($user->fresh()->last_login_at);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.login',
        ]);
    }

    public function test_invalid_credentials_are_rejected_and_audited(): void
    {
        User::factory()->create(['email' => 'user@example.test']);

        $response = $this->from('/login')->post('/login', [
            'email' => 'user@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => null,
            'action' => 'auth.failed',
        ]);
    }

    public function test_suspended_user_cannot_authenticate(): void
    {
        $user = User::factory()->suspended()->create(['email' => 'suspended@example.test']);

        $response = $this->from('/login')->post('/login', [
            'email' => 'suspended@example.test',
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.blocked',
        ]);
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        User::factory()->create(['email' => 'limited@example.test']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => 'limited@example.test',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post('/login', [
            'email' => 'limited@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Too many login attempts',
            (string) session('errors')->first('email'),
        );
        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.logout',
        ]);
    }

    public function test_suspended_session_is_terminated_by_active_middleware(): void
    {
        $user = User::factory()->create();

        Route::middleware(['web', 'active'])
            ->get('/_test/protected', fn () => 'ok');

        $this->actingAs($user)->get('/_test/protected')->assertOk();

        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->actingAs($user)
            ->get('/_test/protected')
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_login_events_are_recorded_once_per_attempt(): void
    {
        User::factory()->create(['email' => 'counted@example.test']);

        $this->post('/login', [
            'email' => 'counted@example.test',
            'password' => 'wrong-password',
        ]);

        $this->assertSame(1, AuditLog::query()->where('action', 'auth.failed')->count());
    }
}
