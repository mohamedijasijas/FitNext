<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymExercise;
use App\Models\GymExerciseRestriction;
use App\Models\GymMedia;
use App\Models\GymMembership;
use App\Models\MemberPlan;
use App\Models\MemberPlanActivation;
use App\Models\MemberPlanVersion;
use App\Models\TrainerAssignment;
use App\Models\WorkoutTemplate;
use App\Services\WorkoutTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkoutScheduleTest extends TestCase
{
    use RefreshDatabase;
    private Gym $gym;
    private GymMembership $owner;
    private GymMembership $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gym = Gym::factory()->create();
        $this->owner = $this->person('owner'); $this->member = $this->person('member');
        $this->loginAs($this->owner);
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-22 12:00:00', 'UTC'));
        $this->gym->update(['timezone' => 'Asia/Colombo']);
    }

    private function person(string $role, ?Gym $gym = null): GymMembership
    {
        return GymMembership::factory()->create(['gym_id' => ($gym ?? $this->gym)->id, 'roles' => [$role]]);
    }

    private function loginAs(GymMembership $membership): void
    {
        $this->app['auth']->forgetGuards(); $this->withToken($membership->user->createToken('plan-test')->plainTextToken);
    }

    private function url(string $suffix = '', ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/members/'.($member ?? $this->member)->id.'/plan'.($suffix === '' ? '' : '/'.$suffix);
    }

    private function mine(string $suffix = ''): string { return '/api/v1/gyms/'.$this->gym->id.'/my-plan'.$suffix; }

    private function exercise(): GymExercise
    {
        $name = 'Exercise '.bin2hex(random_bytes(4));

        return GymExercise::create(['gym_id' => $this->gym->id, 'name' => $name, 'name_key' => mb_strtolower($name), 'primary_muscle' => 'chest',
            'secondary_muscles' => [], 'exercise_type' => 'strength', 'difficulty' => 'beginner', 'instructions' => 'Original approved instructions', 'coaching_cues' => [], 'status' => 'active']);
    }

    private function template(?GymExercise $exercise = null): WorkoutTemplate
    {
        $service = app(WorkoutTemplateService::class);
        $template = $service->create($this->gym, $this->owner->user, ['name' => 'Approved Routine']);
        $template = $service->replace($this->gym, $this->owner->user, $template->id, 1, [[
            'name' => 'Day 1', 'exercises' => [['exercise_id' => ($exercise ?? $this->exercise())->id, 'sets' => [[
                'target_type' => 'reps', 'reps_min' => 8, 'reps_max' => 12, 'weight' => 5, 'weight_unit' => 'kg', 'weight_mode' => 'per_hand', 'rest_seconds' => 60,
            ]]]],
        ]]);

        return $service->publish($this->gym, $this->owner->user, $template->id, $template->revision);
    }

    private function data($response): array { return $response->json('data') + ['revision' => $response->json('meta.plan_revision')]; }

    private function draft(?WorkoutTemplate $template = null): array
    {
        return $this->data($this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => ($template ?? $this->template())->id])->assertCreated());
    }

    private function publish(array $version)
    {
        return $this->postJson($this->url('versions/'.$version['id'].'/publish'), ['revision' => $version['revision']]);
    }

    private function active(?WorkoutTemplate $template = null): array
    {
        $version = $this->data($this->publish($this->draft($template))->assertOk());
        $response = $this->postJson($this->url('versions/'.$version['id'].'/activate'), ['revision' => $version['revision']])->assertOk();
        $version['revision'] = $response->json('data.revision');

        return $version;
    }

    private function document(array $version): array { return $version['document'] + ['revision' => $version['revision']]; }


    protected function tearDown(): void
    {
        \Carbon\CarbonImmutable::setTestNow(); parent::tearDown();
    }
    private function schedule(string $date = '2026-10-22', ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/members/'.($member ?? $this->member)->id.'/schedule'.($date === '' ? '' : '/'.$date);
    }
    private function myWorkout(string $suffix = 'today'): string { return '/api/v1/gyms/'.$this->gym->id.'/my-workouts/'.$suffix; }
    private function input(array $version, int $revision = 0): array
    {
        return ['version_id' => $version['id'], 'day_position' => 1, 'revision' => $revision, 'notes' => 'Bring water'];
    }
    public function test_owner_schedules_active_version_and_reads_calendar(): void
    {
        $v = $this->active();
        $this->putJson($this->schedule(), $this->input($v))->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.date', '2026-10-22');
        $this->getJson($this->schedule('').'?from=2026-10-22&to=2026-10-31')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.timezone', 'Asia/Colombo');
    }
    public function test_member_receives_frozen_day_and_sets(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk(); $this->loginAs($this->member);
        $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'workout')->assertJsonPath('data.workout.day.exercises.0.sets.0.reps_min', 8);
    }
    public function test_unscheduled_today_is_explicit_and_ignores_identity_query(): void
    {
        $this->active(); $this->loginAs($this->member);
        $this->getJson($this->myWorkout().'?member_id='.$this->owner->id)->assertOk()->assertJsonPath('data.state', 'unscheduled')->assertJsonPath('data.workout', null);
    }
    public function test_duplicate_create_conflicts_and_does_not_duplicate_date(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->putJson($this->schedule(), $this->input($v))->assertConflict();
        $this->assertDatabaseCount('workout_schedules', 1);
    }
    public function test_current_revision_updates_and_stale_update_is_rejected(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->putJson($this->schedule(), $this->input($v, 1) + ['ignored' => true])->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($this->schedule(), $this->input($v, 1))->assertConflict();
    }
    public function test_past_dates_cannot_be_written_or_cancelled(): void
    {
        $v = $this->active(); $this->putJson($this->schedule('2026-10-21'), $this->input($v))->assertConflict();
        $this->deleteJson($this->schedule('2026-10-21'), ['revision' => 1])->assertConflict();
    }
    public function test_invalid_dates_and_day_positions_are_rejected(): void
    {
        $v = $this->active(); $input = $this->input($v); $input['day_position'] = 2;
        $this->putJson($this->schedule(), $input)->assertUnprocessable();
        $this->putJson($this->schedule('2026-02-30'), $this->input($v))->assertUnprocessable();
        $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_calendar_range_is_bounded_and_ordered(): void
    {
        $this->getJson($this->schedule('').'?from=2026-10-22&to=2026-11-22')->assertUnprocessable();
        $this->getJson($this->schedule('').'?from=2026-10-22&to=2026-10-21')->assertUnprocessable();
        $this->getJson($this->schedule('').'?from=bad&to=2026-10-22')->assertUnprocessable();
    }
    public function test_draft_or_inactive_plan_cannot_be_scheduled(): void
    {
        $v = $this->draft(); $this->putJson($this->schedule(), $this->input($v))->assertConflict();
        $v = $this->data($this->publish($v)->assertOk()); $this->putJson($this->schedule(), $this->input($v))->assertConflict();
    }
    public function test_cancel_is_idempotent_and_preserves_row(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->deleteJson($this->schedule(), ['revision' => 1])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.revision', 2);
        $this->deleteJson($this->schedule(), ['revision' => 1])->assertOk()->assertJsonPath('data.revision', 2);
        $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'cancelled')->assertJsonPath('data.workout', null);
    }
    public function test_cancel_stale_revision_does_not_change_schedule(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->deleteJson($this->schedule(), ['revision' => 2])->assertConflict();
        $this->assertDatabaseHas('workout_schedules', ['status' => 'scheduled', 'revision' => 1]);
    }
    public function test_cancelled_date_can_be_rescheduled_using_current_revision(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk(); $this->deleteJson($this->schedule(), ['revision' => 1])->assertOk();
        $this->putJson($this->schedule(), $this->input($v, 2))->assertOk()->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.revision', 3);
    }
    public function test_member_cannot_manage_staff_schedule_or_read_other_member(): void
    {
        $v = $this->active(); $this->loginAs($this->member);
        $this->putJson($this->schedule(), $this->input($v))->assertForbidden();
        $this->getJson($this->schedule())->assertForbidden(); $this->deleteJson($this->schedule(), ['revision' => 1])->assertForbidden();
    }
    public function test_unassigned_trainer_cannot_read_or_write_schedule(): void
    {
        $v = $this->active(); $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->putJson($this->schedule(), $this->input($v))->assertNotFound(); $this->getJson($this->schedule())->assertNotFound();
    }
    public function test_foreign_member_cannot_be_scheduled(): void
    {
        $v = $this->active(); $other = $this->person('member', Gym::factory()->create());
        $this->putJson($this->schedule('2026-10-22', $other), $this->input($v))->assertNotFound();
    }
    public function test_deactivated_plan_hides_workout_without_deleting_schedule(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->postJson($this->url('deactivate'), ['revision' => $v['revision']])->assertOk();
        $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'needs_reschedule')->assertJsonPath('data.workout', null);
        $this->assertDatabaseCount('workout_schedules', 1);
    }
    public function test_new_restriction_blocks_workout_and_new_schedule(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $v['document']['days'][0]['exercises'][0]['exercise_id'], 'reason' => 'Review required', 'created_by' => $this->owner->user_id]);
        $this->putJson($this->schedule('2026-10-23'), $this->input($v))->assertUnprocessable();
        $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'requires_review')->assertJsonPath('data.workout', null);
    }
    public function test_today_uses_gym_timezone_across_utc_date_boundary(): void
    {
        $v = $this->active(); $this->putJson($this->schedule('2026-10-23'), $this->input($v))->assertOk();
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-22 20:00:00', 'UTC'));
        $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.date', '2026-10-23')->assertJsonPath('data.state', 'workout');
    }
    public function test_rest_day_has_explicit_state_and_no_exercises(): void
    {
        $draft = $this->draft(); $doc = $this->document($draft); $doc['days'][] = ['name' => 'Recovery', 'is_rest_day' => true, 'exercises' => []];
        $draft = $this->data($this->putJson($this->url('versions/'.$draft['id']), $doc)->assertOk());
        $v = $this->data($this->publish($draft)->assertOk());
        $this->postJson($this->url('versions/'.$v['id'].'/activate'), ['revision' => $v['revision']])->assertOk();
        $input = $this->input($v); $input['day_position'] = 2; $this->putJson($this->schedule(), $input)->assertOk();
        $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'rest_day')->assertJsonCount(0, 'data.workout.day.exercises');
    }
    public function test_inactive_member_and_suspended_gym_are_blocked(): void
    {
        $v = $this->active(); $this->member->update(['status' => 'inactive']);
        $this->putJson($this->schedule(), $this->input($v))->assertUnprocessable();
        $this->member->update(['status' => 'active']); $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->putJson($this->schedule(), $this->input($v))->assertForbidden();
    }
    public function test_staff_without_member_role_cannot_use_my_workouts(): void
    {
        $this->getJson($this->myWorkout())->assertForbidden();
    }
    public function test_member_calendar_and_date_read_are_scoped_to_self(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $other = $this->person('member'); $this->loginAs($other);
        $this->getJson($this->myWorkout('calendar').'?from=2026-10-22&to=2026-10-22&member_id='.$this->member->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->myWorkout('2026-10-22'))->assertOk()->assertJsonPath('data.state', 'unscheduled');
    }

    public function test_assigned_trainer_can_schedule_and_reassignment_revokes_access(): void
    {
        $v = $this->active(); $trainer = $this->person('trainer');
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->loginAs($trainer); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $link->delete(); $this->getJson($this->schedule())->assertNotFound();
        $this->deleteJson($this->schedule(), ['revision' => 1])->assertNotFound();
    }
    public function test_switching_version_requires_explicit_rescheduling(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $draft = $this->data($this->postJson($this->url('versions/'.$v['id'].'/revise'), ['revision' => $v['revision']])->assertCreated());
        $next = $this->data($this->publish($draft)->assertOk());
        $this->postJson($this->url('versions/'.$next['id'].'/activate'), ['revision' => $next['revision']])->assertOk();
        $this->getJson($this->schedule())->assertOk()->assertJsonPath('data.state', 'needs_reschedule')->assertJsonPath('data.workout', null);
        $this->putJson($this->schedule(), $this->input($v, 1))->assertConflict();
        $this->putJson($this->schedule(), $this->input($next, 1))->assertOk();
        $this->getJson($this->schedule())->assertOk()->assertJsonPath('data.state', 'workout')->assertJsonPath('data.workout.version_no', 2);
    }
    public function test_guest_cannot_access_workouts(): void
    {
        $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', '');
        $this->getJson($this->myWorkout())->assertUnauthorized();
        $this->getJson($this->schedule())->assertUnauthorized();
    }
}
