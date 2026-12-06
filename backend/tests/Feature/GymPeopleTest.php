<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GymPeopleTest extends TestCase
{
    use RefreshDatabase;

    private Gym $gym;
    private GymMembership $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gym = Gym::factory()->create();
        $this->owner = $this->person('owner');
        $this->loginAs($this->owner);
    }

    private function person(string $role = 'member', ?Gym $gym = null, array $extra = []): GymMembership
    {
        return GymMembership::factory()->create(array_merge(['gym_id' => ($gym ?? $this->gym)->id, 'roles' => [$role]], $extra));
    }

    private function loginAs(GymMembership $person): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($person->user->createToken('people-test')->plainTextToken);
    }

    private function url(string $path = 'members'): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/'.$path;
    }

    private function payload(string $email = 'new@example.com'): array
    {
        return ['name' => 'New Member', 'email' => $email, 'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123', 'phone' => '0776127991', 'staff_notes' => 'Evening sessions'];
    }

    private function assign(GymMembership $member, ?GymMembership $trainer)
    {
        return $this->putJson($this->url('members/'.$member->id.'/trainer'), ['trainer_id' => $trainer?->id]);
    }

    public function test_guest_cannot_access_people(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '');
        $this->getJson($this->url())->assertUnauthorized();
    }

    public function test_owner_creates_member_and_hashed_account(): void
    {
        $id = $this->postJson($this->url(), $this->payload(' NEW@EXAMPLE.COM '))->assertCreated()
            ->assertJsonPath('data.email', 'new@example.com')->assertJsonPath('data.roles', ['member'])
            ->assertJsonMissingPath('data.password')->json('data.id');
        $membership = GymMembership::findOrFail($id);
        $this->assertTrue(Hash::check('StrongPass123', $membership->user->password));
        $this->assertDatabaseHas('gym_person_profiles', ['membership_id' => $id, 'phone' => '0776127991']);
    }

    public function test_admin_creates_trainer(): void
    {
        $this->loginAs($this->person('admin'));
        $this->postJson($this->url('trainers'), $this->payload())->assertCreated()->assertJsonPath('data.roles', ['trainer']);
    }

    public function test_creation_rejects_privilege_injection(): void
    {
        $this->postJson($this->url(), $this->payload() + ['roles' => ['owner'], 'gym_id' => 999])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_existing_global_account_is_not_attached_or_changed(): void
    {
        $existing = User::factory()->create(['email' => 'new@example.com']);
        $hash = $existing->password;
        $this->postJson($this->url(), $this->payload())->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($hash, $existing->fresh()->password);
        $this->assertDatabaseMissing('gym_memberships', ['gym_id' => $this->gym->id, 'user_id' => $existing->id]);
    }

    public function test_weak_password_and_missing_confirmation_are_rejected(): void
    {
        $data = $this->payload();
        $data['password'] = 'short';
        unset($data['password_confirmation']);
        $this->postJson($this->url(), $data)->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_duplicate_create_does_not_duplicate_membership(): void
    {
        $this->postJson($this->url(), $this->payload())->assertCreated();
        $this->postJson($this->url(), $this->payload())->assertUnprocessable();
        $this->assertDatabaseCount('gym_memberships', 2);
    }

    public function test_add_second_role_to_existing_same_gym_membership(): void
    {
        $member = $this->person();
        $this->postJson($this->url('trainers'), ['existing_membership_id' => $member->id])->assertCreated()
            ->assertJsonPath('data.roles', ['member', 'trainer']);
        $this->assertDatabaseCount('gym_memberships', 2);
        $this->postJson($this->url('trainers'), ['existing_membership_id' => $member->id])->assertUnprocessable();
    }

    public function test_second_role_cannot_attach_cross_gym_or_mix_credentials(): void
    {
        $other = $this->person('member', Gym::factory()->create());
        $this->postJson($this->url('trainers'), ['existing_membership_id' => $other->id])->assertNotFound();
        $this->postJson($this->url('trainers'), ['existing_membership_id' => $this->person()->id] + $this->payload())->assertUnprocessable();
    }

    public function test_owner_profiles_are_protected_from_member_management(): void
    {
        $protected = $this->person('member', null, ['roles' => ['owner', 'member']]);
        $this->patchJson($this->url('members/'.$protected->id), ['name' => 'Hijack'])->assertForbidden();
        $this->patchJson($this->url('members/'.$protected->id.'/status'), ['status' => 'inactive'])->assertForbidden();
        $this->postJson($this->url('trainers'), ['existing_membership_id' => $protected->id])->assertForbidden();
    }

    public function test_search_role_filter_and_pagination_are_scoped_to_gym(): void
    {
        $member = $this->person();
        $member->user->update(['name' => 'Searchable Member']);
        $this->person('trainer');
        $this->person('member', Gym::factory()->create());
        $this->getJson($this->url().'?search=Searchable&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $member->id)->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('trainers'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->getJson($this->url().'?per_page=1000&status=unknown')->assertUnprocessable();
    }

    public function test_profile_edits_are_gym_local_and_can_clear_nullable_fields(): void
    {
        $member = $this->person();
        $other = $this->person('member', Gym::factory()->create(), ['user_id' => $member->user_id]);
        $original = $member->user->name;
        $this->patchJson($this->url('members/'.$member->id), ['name' => 'Gym Name', 'phone' => '123', 'staff_notes' => 'Private'])
            ->assertOk()->assertJsonPath('data.name', 'Gym Name');
        $this->patchJson($this->url('members/'.$member->id), ['phone' => null, 'staff_notes' => null])->assertOk()
            ->assertJsonPath('data.phone', null)->assertJsonPath('data.staff_notes', null);
        $this->assertSame($original, $member->user->fresh()->name);
        $this->assertDatabaseMissing('gym_person_profiles', ['membership_id' => $other->id]);
    }

    public function test_profile_update_cannot_change_identity_or_roles(): void
    {
        $member = $this->person();
        $this->patchJson($this->url('members/'.$member->id), ['email' => 'hijack@example.com', 'roles' => ['admin']])->assertUnprocessable();
        $this->assertSame(['member'], $member->fresh()->roles);
    }

    public function test_wrong_gym_and_wrong_role_targets_return_not_found(): void
    {
        $foreign = $this->person('member', Gym::factory()->create());
        $trainer = $this->person('trainer');
        foreach ([$foreign->id, $trainer->id] as $id) {
            $this->getJson($this->url('members/'.$id))->assertNotFound();
            $this->patchJson($this->url('members/'.$id), ['name' => 'Changed'])->assertNotFound();
            $this->patchJson($this->url('members/'.$id.'/status'), ['status' => 'inactive'])->assertNotFound();
        }
    }

    public function test_members_cannot_read_or_manage_directory(): void
    {
        $member = $this->person();
        $this->loginAs($member);
        $this->getJson($this->url())->assertForbidden();
        $this->getJson($this->url('trainers'))->assertForbidden();
        $this->getJson($this->url('members/'.$member->id))->assertForbidden();
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        $this->patchJson($this->url('members/'.$member->id), ['name' => 'No'])->assertForbidden();
    }

    public function test_assignment_reassignment_and_retry_preserve_history(): void
    {
        $member = $this->person();
        $first = $this->person('trainer');
        $second = $this->person('trainer');
        $this->assign($member, $first)->assertOk()->assertJsonPath('data.trainer.id', $first->id);
        $this->assign($member, $first)->assertOk();
        $this->assertDatabaseCount('trainer_assignment_events', 1);
        $this->assign($member, $second)->assertOk()->assertJsonPath('data.trainer.id', $second->id);
        $this->assertDatabaseCount('trainer_assignments', 1);
        $this->assertDatabaseHas('trainer_assignment_events', ['previous_trainer_id' => $first->id, 'trainer_id' => $second->id]);
        $this->getJson($this->url('members/'.$member->id.'/trainer-history'))->assertOk()->assertJsonPath('total', 2);
    }

    public function test_assignment_can_be_removed_and_removal_is_idempotent(): void
    {
        $member = $this->person();
        $this->assign($member, $this->person('trainer'))->assertOk();
        $this->assign($member, null)->assertOk()->assertJsonPath('data.trainer', null);
        $this->assign($member, null)->assertOk();
        $this->assertDatabaseCount('trainer_assignment_events', 2);
    }

    public function test_cross_gym_and_wrong_role_trainers_are_rejected(): void
    {
        $member = $this->person();
        $this->assign($member, $this->person('trainer', Gym::factory()->create()))->assertNotFound();
        $this->assign($member, $this->person())->assertNotFound();
        $this->assertDatabaseCount('trainer_assignments', 0);
    }

    public function test_inactive_member_trainer_or_account_cannot_be_assigned(): void
    {
        $member = $this->person();
        $trainer = $this->person('trainer', null, ['status' => 'inactive']);
        $this->assign($member, $trainer)->assertUnprocessable();
        $trainer->update(['status' => 'active']);
        $trainer->user->forceFill(['is_active' => false])->save();
        $this->assign($member, $trainer)->assertUnprocessable();
        $trainer->user->forceFill(['is_active' => true])->save();
        $member->update(['status' => 'inactive']);
        $this->assign($member, $trainer)->assertUnprocessable();
    }

    public function test_trainer_cannot_assign_self_or_manage_people(): void
    {
        $dual = $this->person('member', null, ['roles' => ['trainer', 'member']]);
        $this->assign($dual, $dual)->assertUnprocessable();
        $other = $this->person();
        $this->loginAs($dual);
        $this->assign($other, $dual)->assertForbidden();
        $this->postJson($this->url('trainers'), $this->payload())->assertForbidden();
        $this->patchJson($this->url('members/'.$other->id), ['name' => 'No'])->assertForbidden();
        $this->patchJson($this->url('members/'.$other->id.'/status'), ['status' => 'inactive'])->assertForbidden();
    }

    public function test_trainer_only_reads_assigned_members_and_loses_access_after_reassignment(): void
    {
        $trainer = $this->person('trainer');
        $next = $this->person('trainer');
        $member = $this->person();
        $unassigned = $this->person();
        $this->assign($member, $trainer)->assertOk();
        $this->loginAs($trainer);
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $member->id);
        $this->getJson($this->url('members/'.$member->id))->assertOk();
        $this->getJson($this->url('members/'.$unassigned->id))->assertNotFound();
        $this->getJson($this->url('members/'.$member->id.'/trainer-history'))->assertForbidden();
        $this->getJson($this->url('trainers'))->assertForbidden();
        $this->loginAs($this->owner);
        $this->assign($member, $next)->assertOk();
        $this->loginAs($trainer);
        $this->getJson($this->url('members/'.$member->id))->assertNotFound();
        $this->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_deactivating_trainer_releases_members_and_reactivation_does_not_restore_links(): void
    {
        $trainer = $this->person('trainer');
        $one = $this->person();
        $two = $this->person();
        $this->assign($one, $trainer)->assertOk();
        $this->assign($two, $trainer)->assertOk();
        $this->patchJson($this->url('trainers/'.$trainer->id.'/status'), ['status' => 'inactive'])->assertOk();
        $this->assertSame(0, DB::table('trainer_assignments')->whereNotNull('trainer_id')->count());
        $this->assertDatabaseCount('trainer_assignment_events', 4);
        $this->patchJson($this->url('trainers/'.$trainer->id.'/status'), ['status' => 'active'])->assertOk();
        $this->getJson($this->url('members/'.$one->id))->assertOk()->assertJsonPath('data.trainer', null);
    }

    public function test_deactivating_member_is_gym_local_and_releases_assignment(): void
    {
        $member = $this->person();
        $other = $this->person('member', Gym::factory()->create(), ['user_id' => $member->user_id]);
        $this->assign($member, $this->person('trainer'))->assertOk();
        $this->patchJson($this->url('members/'.$member->id.'/status'), ['status' => 'inactive'])->assertOk()->assertJsonPath('data.trainer', null);
        $this->assertTrue($member->user->fresh()->is_active);
        $this->assertSame('active', $other->fresh()->status);
        $this->loginAs($member);
        $this->getJson($this->url())->assertNotFound();
        $this->getJson('/api/v1/gyms/'.$other->gym_id)->assertOk();
    }

    public function test_status_filter_and_validation(): void
    {
        $inactive = $this->person('member', null, ['status' => 'inactive']);
        $this->person();
        $this->getJson($this->url().'?status=inactive')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $inactive->id);
        $this->patchJson($this->url('members/'.$inactive->id.'/status'), ['status' => 'deleted'])->assertUnprocessable();
    }

    public function test_foreign_gym_access_and_suspended_gym_are_blocked(): void
    {
        $foreign = Gym::factory()->create();
        $this->getJson('/api/v1/gyms/'.$foreign->id.'/members')->assertNotFound();
        $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), $this->payload())->assertForbidden();
    }
}
