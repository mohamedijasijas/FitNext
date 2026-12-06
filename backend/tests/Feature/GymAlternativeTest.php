<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymExerciseAlternative;
use App\Models\GymExerciseRestriction;
use App\Models\GymMembership;
use App\Models\TrainerAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymAlternativeTest extends TestCase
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

    private function person(string $role, ?Gym $gym = null, array $extra = []): GymMembership
    {
        return GymMembership::factory()->create(array_merge(['gym_id' => ($gym ?? $this->gym)->id, 'roles' => [$role]], $extra));
    }

    private function loginAs(GymMembership $person): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($person->user->createToken('alternative-test')->plainTextToken);
    }

    private function url(string $path): string { return '/api/v1/gyms/'.$this->gym->id.'/'.$path; }

    private function exercise(string $name, ?Gym $gym = null, string $status = 'active'): GymExercise
    {
        return GymExercise::create(['gym_id' => ($gym ?? $this->gym)->id, 'name' => $name, 'name_key' => mb_strtolower($name),
            'primary_muscle' => 'chest', 'secondary_muscles' => [], 'exercise_type' => 'strength', 'difficulty' => 'beginner',
            'instructions' => 'Trainer-approved instructions', 'coaching_cues' => [], 'status' => $status]);
    }

    private function approve(GymExercise $source, GymExercise $target, array $data = [])
    {
        return $this->putJson($this->url('exercises/'.$source->id.'/alternatives/'.$target->id), $data);
    }

    private function restriction(GymMembership $member, GymExercise $exercise): string
    {
        return $this->url('members/'.$member->id.'/exercise-restrictions/'.$exercise->id);
    }

    public function test_trainer_approves_directional_alternative_and_repeated_put_does_not_duplicate(): void
    {
        $one = $this->exercise('Source');
        $two = $this->exercise('Target');
        $trainer = $this->person('trainer');
        $this->loginAs($trainer);
        $this->approve($one, $two, ['priority' => 2, 'notes' => 'Trainer approved'])->assertOk()->assertJsonPath('data.approved_by', $trainer->user_id);
        $this->approve($one, $two, ['notes' => 'Revised note'])->assertOk()->assertJsonPath('data.priority', 2);
        $this->assertDatabaseCount('gym_exercise_alternatives', 1);
        $this->getJson($this->url('exercises/'.$two->id.'/alternatives'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_self_and_cross_gym_alternatives_are_rejected(): void
    {
        $one = $this->exercise('Source');
        $foreign = $this->exercise('Foreign', Gym::factory()->create());
        $this->approve($one, $one)->assertUnprocessable();
        $this->approve($one, $foreign)->assertNotFound();
        $this->approve($foreign, $one)->assertNotFound();
        $this->assertDatabaseCount('gym_exercise_alternatives', 0);
    }

    public function test_archived_exercises_cannot_be_newly_approved(): void
    {
        $active = $this->exercise('Active');
        $archived = $this->exercise('Archived', null, 'archived');
        $this->approve($active, $archived)->assertStatus(409);
        $this->approve($archived, $active)->assertStatus(409);
    }

    public function test_alternatives_are_sorted_by_priority_and_archived_targets_are_hidden(): void
    {
        $source = $this->exercise('Source');
        $slow = $this->exercise('Second');
        $first = $this->exercise('First');
        $this->approve($source, $slow, ['priority' => 10])->assertOk();
        $this->approve($source, $first, ['priority' => 1])->assertOk();
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.alternative_id', $first->id);
        $first->update(['status' => 'archived']);
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('gym_exercise_alternatives', 2);
        $source->update(['status' => 'archived']);
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.source_archived', true);
    }

    public function test_available_filter_excludes_targets_with_unavailable_equipment(): void
    {
        $source = $this->exercise('Source');
        $free = $this->exercise('Equipment Free');
        $machine = $this->exercise('Machine');
        $equipment = GymEquipment::create(['gym_id' => $this->gym->id, 'name' => 'Bench', 'code' => 'BENCH-01', 'status' => 'maintenance']);
        $machine->equipment()->attach($equipment->id);
        $this->approve($source, $free)->assertOk();
        $this->approve($source, $machine)->assertOk();
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives').'?available_only=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.alternative_id', $free->id);
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_alternative_can_be_removed_without_changing_exercises(): void
    {
        $source = $this->exercise('Source');
        $target = $this->exercise('Target');
        $this->approve($source, $target)->assertOk();
        $this->deleteJson($this->url('exercises/'.$source->id.'/alternatives/'.$target->id))->assertNoContent();
        $this->assertDatabaseCount('gym_exercise_alternatives', 0);
        $this->assertDatabaseCount('gym_exercises', 2);
    }

    public function test_invalid_priority_and_approval_injection_are_rejected(): void
    {
        $source = $this->exercise('Source');
        $target = $this->exercise('Target');
        $this->approve($source, $target, ['priority' => 0])->assertUnprocessable();
        $this->approve($source, $target, ['approved_by' => 999, 'gym_id' => 999])->assertUnprocessable();
        $this->assertDatabaseCount('gym_exercise_alternatives', 0);
    }

    public function test_member_and_guest_cannot_manage_or_read_staff_alternatives(): void
    {
        $source = $this->exercise('Source');
        $target = $this->exercise('Target');
        $this->loginAs($this->person('member'));
        $this->approve($source, $target)->assertForbidden();
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '');
        $this->approve($source, $target)->assertUnauthorized();
    }

    public function test_owner_records_updates_and_removes_member_exercise_restriction(): void
    {
        $member = $this->person('member');
        $exercise = $this->exercise('Target');
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'Trainer review required'])->assertOk();
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'Updated restriction'])->assertOk();
        $this->assertDatabaseCount('gym_exercise_restrictions', 1);
        $this->getJson($this->url('members/'.$member->id.'/exercise-restrictions'))->assertOk()->assertJsonPath('data.0.reason', 'Updated restriction');
        $this->deleteJson($this->restriction($member, $exercise))->assertNoContent();
        $this->assertDatabaseCount('gym_exercise_restrictions', 0);
    }

    public function test_assigned_trainer_can_manage_restrictions_but_unassigned_trainer_cannot(): void
    {
        $member = $this->person('member');
        $trainer = $this->person('trainer');
        $other = $this->person('trainer');
        $exercise = $this->exercise('Target');
        TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $member->id, 'trainer_id' => $trainer->id, 'assigned_by' => $this->owner->user_id]);
        $this->loginAs($trainer);
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'Review required'])->assertOk();
        $this->loginAs($other);
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'No'])->assertNotFound();
        $this->getJson($this->url('members/'.$member->id.'/exercise-restrictions'))->assertNotFound();
        $this->deleteJson($this->restriction($member, $exercise))->assertNotFound();
    }

    public function test_member_aware_alternatives_exclude_restrictions_and_flag_source(): void
    {
        $member = $this->person('member');
        $source = $this->exercise('Source');
        $allowed = $this->exercise('Allowed');
        $blocked = $this->exercise('Blocked');
        $this->approve($source, $allowed)->assertOk();
        $this->approve($source, $blocked)->assertOk();
        $this->putJson($this->restriction($member, $blocked), ['reason' => 'Excluded'])->assertOk();
        $this->putJson($this->restriction($member, $source), ['reason' => 'Review original exercise'])->assertOk();
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives').'?member_id='.$member->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.alternative_id', $allowed->id)->assertJsonPath('meta.source_restricted', true);
        $this->getJson($this->url('exercises/'.$source->id.'/alternatives'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.member_id', null);
    }

    public function test_member_filter_cannot_leak_unassigned_or_foreign_restrictions(): void
    {
        $source = $this->exercise('Source');
        $member = $this->person('member');
        $foreign = $this->person('member', Gym::factory()->create());
        $this->loginAs($this->person('trainer'));
        foreach ([$member->id, $foreign->id] as $id) {
            $this->getJson($this->url('exercises/'.$source->id.'/alternatives').'?member_id='.$id)->assertNotFound();
        }
    }

    public function test_cross_gym_restriction_member_or_exercise_is_rejected(): void
    {
        $member = $this->person('member');
        $other = Gym::factory()->create();
        $foreignMember = $this->person('member', $other);
        $exercise = $this->exercise('Own');
        $foreignExercise = $this->exercise('Foreign', $other);
        $this->putJson($this->restriction($member, $foreignExercise), ['reason' => 'No'])->assertNotFound();
        $this->putJson($this->restriction($foreignMember, $exercise), ['reason' => 'No'])->assertNotFound();
        $this->assertDatabaseCount('gym_exercise_restrictions', 0);
    }

    public function test_restriction_requires_reason_and_active_member(): void
    {
        $member = $this->person('member');
        $exercise = $this->exercise('Own');
        $this->putJson($this->restriction($member, $exercise), [])->assertUnprocessable();
        $member->update(['status' => 'inactive']);
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'Review'])->assertUnprocessable();
    }

    public function test_reassignment_immediately_revokes_former_trainers_restriction_access(): void
    {
        $member = $this->person('member');
        $old = $this->person('trainer');
        $next = $this->person('trainer');
        $exercise = $this->exercise('Own');
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $member->id, 'trainer_id' => $old->id]);
        $this->loginAs($old);
        $this->putJson($this->restriction($member, $exercise), ['reason' => 'Review'])->assertOk();
        $link->update(['trainer_id' => $next->id]);
        $this->deleteJson($this->restriction($member, $exercise))->assertNotFound();
        $this->assertDatabaseCount('gym_exercise_restrictions', 1);
    }

    public function test_suspended_gym_cannot_approve_alternatives(): void
    {
        $source = $this->exercise('Source');
        $target = $this->exercise('Target');
        $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->approve($source, $target)->assertForbidden();
    }
}
