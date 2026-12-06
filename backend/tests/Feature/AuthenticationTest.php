<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_is_public(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('data.module', 'foundation');
    }

    public function test_registration_normalizes_email_and_does_not_allow_privilege_fields(): void
    {
        $this->postJson('/api/v1/auth/register', ['name' => 'Ijas', 'email' => ' IJAS@example.com ', 'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123', 'is_active' => false, 'auth_version' => 99, 'roles' => ['owner']])
            ->assertCreated()->assertJsonPath('data.email', 'ijas@example.com')->assertJsonPath('data.is_active', true)->assertJsonMissingPath('data.password');
        $user = User::first();
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertSame(1, $user->auth_version);
        $this->assertDatabaseCount('gym_memberships', 0);
    }

    public function test_registration_rejects_duplicate_email_and_weak_password(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);
        $this->postJson('/api/v1/auth/register', ['name' => 'Owner', 'email' => 'OWNER@example.com', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_browser_login_regenerates_session_and_stores_auth_version(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'StrongPass123'])
            ->assertOk()->assertSessionHas('auth_version', 1)->assertJsonPath('data.id', $user->id);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_browser_logout_clears_authentication(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'StrongPass123'])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_invalid_and_inactive_logins_are_rejected(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'StrongPass123'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'unknown@example.com', 'password' => 'WrongPass123'])->assertUnprocessable();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_throttle_blocks_repeated_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/token', ['email' => 'missing@example.com', 'password' => 'WrongPass123'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/token', ['email' => 'missing@example.com', 'password' => 'WrongPass123'])->assertStatus(429);
    }

    public function test_me_requires_authentication_and_returns_no_password(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonMissingPath('data.user.password');
    }

    public function test_api_login_returns_an_expiring_hashed_token(): void
    {
        $user = User::factory()->create();
        $response = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'StrongPass123', 'device_name' => 'Postman'])->assertOk();
        $plain = $response->json('data.access_token');
        $this->assertNotSame($plain, $user->tokens()->first()->token);
        $this->assertNotNull($user->tokens()->first()->expires_at);
        $this->withToken($plain)->getJson('/api/v1/me')->assertOk();
    }

    public function test_expired_and_revoked_tokens_cannot_authenticate(): void
    {
        $user = User::factory()->create();
        $expired = $user->createToken('expired', ['*'], now()->subMinute())->plainTextToken;
        $this->withToken($expired)->getJson('/api/v1/me')->assertUnauthorized();
        $active = $user->createToken('active')->plainTextToken;
        $other = $user->createToken('other')->plainTextToken;
        $this->withToken($active)->postJson('/api/v1/auth/token/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->app['auth']->forgetGuards();
        $this->withToken($active)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/v1/me')->assertOk();
    }

    public function test_inactive_account_is_blocked_even_with_an_existing_token(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('one')->plainTextToken;
        $user->createToken('two');
        $this->withToken($first)->postJson('/api/v1/auth/logout-all')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame(2, $user->fresh()->auth_version);
        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_forgot_password_does_not_expose_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $existing = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->json('message');
        $missing = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.com'])->assertOk()->json('message');
        $this->assertSame($existing, $missing);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_changes_password_and_revokes_all_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('old');
        $token = Password::createToken($user);
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'NewStrongPass123', 'password_confirmation' => 'NewStrongPass123'])->assertOk();
        $this->assertTrue(Hash::check('NewStrongPass123', $user->fresh()->password));
        $this->assertSame(2, $user->fresh()->auth_version);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'AnotherPass123', 'password_confirmation' => 'AnotherPass123'])->assertUnprocessable();
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'NewStrongPass123', 'password_confirmation' => 'NewStrongPass123'])->assertUnprocessable();
    }

    public function test_old_browser_session_is_rejected_after_auth_version_changes(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'StrongPass123'])->assertOk();
        $user->increment('auth_version');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Origin' => 'http://localhost:5173'])->getJson('/api/v1/me')->assertUnauthorized();
    }
}
