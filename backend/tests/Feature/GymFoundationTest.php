<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function loginToken(User $user): void
    {
        $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function gymData(): array
    {
        return ['name' => 'FitNext Demo Gym', 'slug' => 'fitnext-demo', 'timezone' => 'Asia/Colombo', 'country_code' => 'LK'];
    }

    public function test_guest_cannot_create_gym(): void
    {
        $this->postJson('/api/v1/gyms', $this->gymData())->assertUnauthorized();
    }

    public function test_gym_onboarding_creates_owner_membership_atomically(): void
    {
        $user = User::factory()->create();
        $this->loginToken($user);
        $gymId = $this->postJson('/api/v1/gyms', $this->gymData() + ['status' => 'suspended', 'user_id' => 999])->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $membership = GymMembership::first();
        $this->assertSame($user->id, $membership->user_id);
        $this->assertSame($gymId, $membership->gym_id);
        $this->assertSame(['owner'], $membership->roles);
    }

    public function test_invalid_timezone_and_duplicate_slug_are_rejected(): void
    {
        $this->loginToken(User::factory()->create());
        Gym::factory()->create(['slug' => 'fitnext-demo']);
        $data = $this->gymData();
        $data['timezone'] = 'Invalid/Zone';
        $this->postJson('/api/v1/gyms', $data)->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'slug']);
        $this->assertDatabaseCount('gyms', 1);
        $this->assertDatabaseCount('gym_memberships', 0);
    }

    public function test_list_only_contains_own_active_gyms(): void
    {
        $user = User::factory()->create();
        $own = Gym::factory()->create();
        $other = Gym::factory()->create();
        $inactive = Gym::factory()->create(['status' => 'suspended']);
        GymMembership::factory()->create(['gym_id' => $own->id, 'user_id' => $user->id]);
        GymMembership::factory()->create(['gym_id' => $inactive->id, 'user_id' => $user->id]);
        $this->loginToken($user);
        $this->getJson('/api/v1/gyms')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)->assertJsonMissing(['id' => $other->id]);
    }

    public function test_cross_gym_reads_and_updates_return_not_found(): void
    {
        $other = Gym::factory()->create();
        $this->loginToken(User::factory()->create());
        $this->getJson("/api/v1/gyms/{$other->id}")->assertNotFound();
        $this->getJson("/api/v1/gyms/{$other->id}/context")->assertNotFound();
        $this->patchJson("/api/v1/gyms/{$other->id}", ['name' => 'Changed'])->assertNotFound();
        $this->assertNotSame('Changed', $other->fresh()->name);
    }

    public function test_member_can_read_but_cannot_update_gym(): void
    {
        $membership = GymMembership::factory()->create();
        $this->loginToken($membership->user);
        $this->getJson("/api/v1/gyms/{$membership->gym_id}")->assertOk();
        $this->getJson("/api/v1/gyms/{$membership->gym_id}/context")
            ->assertOk()
            ->assertJsonPath('data.permissions', [
                'gym.view' => true,
                'gym.update' => false,
            ]);
        $this->patchJson("/api/v1/gyms/{$membership->gym_id}", ['name' => 'Changed'])->assertForbidden();
    }

    public function test_owner_and_admin_can_update_gym(): void
    {
        foreach (['owner', 'admin'] as $role) {
            $membership = GymMembership::factory()->create(['roles' => [$role]]);
            $this->app['auth']->forgetGuards();
            $this->loginToken($membership->user);
            $this->patchJson("/api/v1/gyms/{$membership->gym_id}", ['name' => 'Updated Gym', 'status' => 'suspended', 'slug' => 'hijacked'])->assertOk()->assertJsonPath('data.name', 'Updated Gym');
            $this->assertSame('active', $membership->gym->fresh()->status);
            $this->assertNotSame('hijacked', $membership->gym->fresh()->slug);
        }
    }

    public function test_roles_are_scoped_to_each_gym(): void
    {
        $user = User::factory()->create();
        $owner = GymMembership::factory()->create(['user_id' => $user->id, 'roles' => ['owner']]);
        $member = GymMembership::factory()->create(['user_id' => $user->id, 'roles' => ['trainer', 'member']]);
        $this->loginToken($user);
        $this->patchJson("/api/v1/gyms/{$owner->gym_id}", ['name' => 'Owner Gym'])->assertOk();
        $this->patchJson("/api/v1/gyms/{$member->gym_id}", ['name' => 'Other Gym'])->assertForbidden();
        $this->getJson("/api/v1/gyms/{$member->gym_id}/context")->assertOk()->assertJsonPath('data.roles', ['trainer', 'member']);
    }

    public function test_inactive_membership_and_suspended_gym_block_access(): void
    {
        $membership = GymMembership::factory()->create(['status' => 'inactive']);
        $this->loginToken($membership->user);
        $this->getJson("/api/v1/gyms/{$membership->gym_id}")->assertNotFound();
        $membership->update(['status' => 'active']);
        $membership->gym->forceFill(['status' => 'suspended'])->save();
        $this->getJson("/api/v1/gyms/{$membership->gym_id}")->assertForbidden();
    }

    public function test_me_returns_membership_roles_without_other_members_data(): void
    {
        $membership = GymMembership::factory()->create(['roles' => ['trainer', 'member']]);
        $other = User::factory()->create();
        GymMembership::factory()->create(['gym_id' => $membership->gym_id, 'user_id' => $other->id]);
        $this->loginToken($membership->user);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonCount(1, 'data.memberships')->assertJsonPath('data.memberships.0.roles', ['trainer', 'member'])->assertJsonMissing(['email' => $other->email]);
    }
}
