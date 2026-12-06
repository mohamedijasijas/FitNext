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

class WorkoutSessionTest extends TestCase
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

    private function sessions(string $suffix = ''): string { return '/api/v1/gyms/'.$this->gym->id.'/my-sessions'.($suffix === '' ? '' : '/'.$suffix); }
    private function ready(?array $version = null, string $date = '2026-10-22'): array
    {
        $version ??= $this->active();
        $row = $this->putJson($this->schedule($date), $this->input($version))->assertOk()->json('data');
        return $row;
    }
    private function started(): array
    {
        $schedule = $this->ready(); $this->loginAs($this->member);
        return $this->postJson($this->sessions(), ['schedule_id' => $schedule['id'], 'schedule_revision' => $schedule['revision']])->assertOk()->json('data');
    }
    private function recordUrl(array $session, int $exercise = 1, int $set = 1): string
    {
        return $this->sessions($session['id'].'/exercises/'.$exercise.'/sets/'.$set);
    }
    private function performance(int $revision = 1): array
    {
        return ['revision' => $revision, 'status' => 'completed', 'reps' => 10, 'weight' => 7.5, 'weight_unit' => 'kg', 'weight_mode' => 'per_hand'];
    }
    public function test_start_freezes_workout_and_initializes_pending_sets(): void
    {
        $s = $this->started(); $this->assertSame('in_progress', $s['status']); $this->assertSame('pending', $s['sets'][0]['status']);
        $this->assertSame(8, $s['workout']['day']['exercises'][0]['sets'][0]['reps_min']); $this->assertSame(1, $s['revision']);
    }
    public function test_duplicate_start_returns_existing_session(): void
    {
        $s = $this->started(); $this->postJson($this->sessions(), ['schedule_id' => $s['schedule_id'], 'schedule_revision' => 1])->assertOk()->assertJsonPath('data.id', $s['id']);
        $this->assertDatabaseCount('workout_sessions', 1);
    }
    public function test_future_schedule_cannot_start(): void
    {
        $row = $this->ready(null, '2026-10-23'); $this->loginAs($this->member);
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertConflict();
    }
    public function test_stale_schedule_revision_cannot_start(): void
    {
        $row = $this->ready(); $this->loginAs($this->member);
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 2])->assertConflict();
    }
    public function test_cancelled_schedule_cannot_start(): void
    {
        $row = $this->ready(); $this->deleteJson($this->schedule(), ['revision' => 1])->assertOk(); $this->loginAs($this->member);
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 2])->assertConflict();
    }
    public function test_no_active_plan_blocks_start(): void
    {
        $v = $this->active(); $row = $this->ready($v); $this->postJson($this->url('deactivate'), ['revision' => $v['revision']])->assertOk();
        $this->loginAs($this->member); $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertConflict();
    }
    public function test_foreign_member_schedule_id_returns_not_found(): void
    {
        $row = $this->ready(); $this->loginAs($this->person('member'));
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertNotFound();
    }
    public function test_only_one_in_progress_session_even_across_dates(): void
    {
        $v = $this->active(); $this->ready($v); $tomorrow = $this->ready($v, '2026-10-23'); $this->loginAs($this->member);
        $row = $this->getJson($this->myWorkout())->assertOk()->json('data.schedule');
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertOk();
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-23 12:00:00', 'UTC'));
        $this->postJson($this->sessions(), ['schedule_id' => $tomorrow['id'], 'schedule_revision' => 1])->assertConflict();
    }
    public function test_record_reps_and_actual_load_without_changing_targets(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s), $this->performance())->assertOk()
            ->assertJsonPath('data.revision', 2)->assertJsonPath('data.sets.0.reps', 10)->assertJsonPath('data.sets.0.weight', '7.50')
            ->assertJsonPath('data.workout.day.exercises.0.sets.0.weight', '5.00');
    }
    public function test_stale_session_revision_preserves_existing_result(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s), $this->performance())->assertOk();
        $this->putJson($this->recordUrl($s), $this->performance())->assertConflict();
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.sets.0.reps', 10);
    }
    public function test_out_of_range_set_cannot_create_extra_log(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s, 2), $this->performance())->assertNotFound();
        $this->putJson($this->recordUrl($s, 1, 2), $this->performance())->assertNotFound();
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonCount(1, 'data.sets');
    }
    public function test_reps_and_time_are_exclusive(): void
    {
        $s = $this->started(); $input = $this->performance(); $input['duration_seconds'] = 30;
        $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
        unset($input['reps']); $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
    }
    public function test_numeric_weight_requires_unit_and_basis(): void
    {
        $s = $this->started(); $input = $this->performance(); unset($input['weight_unit']); $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
        $input = $this->performance(); $input['weight_mode'] = 'bodyweight'; $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
    }
    public function test_bodyweight_result_can_omit_numeric_load(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'completed', 'reps' => 10, 'weight_mode' => 'bodyweight'])->assertOk()->assertJsonPath('data.sets.0.weight', null);
    }
    public function test_invalid_result_values_do_not_mutate_session(): void
    {
        $s = $this->started(); $input = $this->performance(); $input['reps'] = -1;
        $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
        $input = $this->performance(); $input['weight'] = 2001; $this->putJson($this->recordUrl($s), $input)->assertUnprocessable();
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.revision', 1);
    }
    public function test_skip_requires_reason_and_no_performance_values(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'skipped'])->assertUnprocessable();
        $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'skipped', 'notes' => 'Equipment busy', 'reps' => 1])->assertUnprocessable();
        $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'skipped', 'notes' => 'Equipment busy'])->assertOk()->assertJsonPath('data.sets.0.status', 'skipped');
    }
    public function test_pending_or_all_skipped_session_cannot_complete(): void
    {
        $s = $this->started(); $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 1])->assertUnprocessable();
        $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'skipped', 'notes' => 'Stop today'])->assertOk();
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2])->assertUnprocessable();
    }
    public function test_complete_is_idempotent_and_closed_session_is_immutable(): void
    {
        $s = $this->started(); $this->putJson($this->recordUrl($s), $this->performance())->assertOk();
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2, 'notes' => 'Good session'])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.revision', 3);
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2])->assertOk()->assertJsonPath('data.revision', 3);
        $this->putJson($this->recordUrl($s), $this->performance(3))->assertConflict();
        $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 3])->assertConflict();
    }
    public function test_abandon_preserves_logs_and_does_not_restart_same_schedule(): void
    {
        $s = $this->started(); $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 1, 'notes' => 'Leaving'])->assertOk()->assertJsonPath('data.status', 'abandoned');
        $this->postJson($this->sessions(), ['schedule_id' => $s['schedule_id'], 'schedule_revision' => 1])->assertOk()->assertJsonPath('data.status', 'abandoned');
        $this->assertDatabaseCount('workout_sessions', 1);
    }
    public function test_other_member_cannot_read_record_or_close_session(): void
    {
        $s = $this->started(); $this->loginAs($this->person('member'));
        $this->getJson($this->sessions($s['id']))->assertNotFound(); $this->putJson($this->recordUrl($s), $this->performance())->assertNotFound();
        $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 1])->assertNotFound();
        $this->getJson($this->sessions().'?member_id='.$this->member->id)->assertOk()->assertJsonCount(0, 'data');
    }
    public function test_member_cannot_inject_identity_status_or_targets(): void
    {
        $s = $this->started(); $input = $this->performance() + ['member_id' => $this->owner->id, 'workout_snapshot' => [], 'ended_at' => '2000-01-01'];
        $this->putJson($this->recordUrl($s), $input)->assertOk()->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.workout.plan_name', 'Approved Routine');
        $this->assertDatabaseHas('workout_sessions', ['id' => $s['id'], 'member_id' => $this->member->id, 'ended_at' => null]);
    }
    public function test_owner_reads_member_history_but_cannot_write_as_member(): void
    {
        $s = $this->started(); $this->loginAs($this->owner); $path = '/api/v1/gyms/'.$this->gym->id.'/members/'.$this->member->id.'/sessions';
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.workout');
        $this->getJson($path.'/'.$s['id'])->assertOk()->assertJsonPath('data.id', $s['id']);
        $this->putJson($this->recordUrl($s), $this->performance())->assertForbidden();
    }
    public function test_assigned_trainer_history_access_ends_on_reassignment(): void
    {
        $s = $this->started(); $trainer = $this->person('trainer');
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]); $this->loginAs($trainer);
        $path = '/api/v1/gyms/'.$this->gym->id.'/members/'.$this->member->id.'/sessions/'.$s['id'];
        $this->getJson($path)->assertOk(); $link->delete(); $this->getJson($path)->assertNotFound();
    }
    public function test_history_filter_and_pagination_are_validated(): void
    {
        $this->started(); $this->getJson($this->sessions().'?status=completed')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.per_page', 20);
        $this->getJson($this->sessions().'?status=invalid')->assertUnprocessable(); $this->getJson($this->sessions().'?page=0')->assertUnprocessable();
    }
    public function test_restriction_blocks_record_and_complete_but_allows_abandon(): void
    {
        $s = $this->started(); $id = $s['workout']['day']['exercises'][0]['exercise_id'];
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $id, 'reason' => 'Stop pending review', 'created_by' => $this->owner->user_id]);
        $this->putJson($this->recordUrl($s), $this->performance())->assertUnprocessable();
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 1])->assertUnprocessable();
        $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 1])->assertOk();
    }
    public function test_suspended_gym_and_inactive_member_block_session_access(): void
    {
        $s = $this->started(); $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->getJson($this->sessions($s['id']))->assertForbidden();
        $this->gym->forceFill(['status' => 'active'])->save(); $this->member->update(['status' => 'inactive']);
        $this->getJson($this->sessions($s['id']))->assertNotFound();
    }
    public function test_guest_cannot_start_or_read_history(): void
    {
        $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', '');
        $this->getJson($this->sessions())->assertUnauthorized();
        $this->postJson($this->sessions(), ['schedule_id' => 1, 'schedule_revision' => 1])->assertUnauthorized();
    }
    public function test_catalogue_edits_do_not_rewrite_session_snapshot(): void
    {
        $s = $this->started(); $id = $s['workout']['day']['exercises'][0]['exercise_id'];
        GymExercise::findOrFail($id)->update(['instructions' => 'Changed later']);
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.workout.day.exercises.0.exercise.instructions', 'Original approved instructions');
    }
    public function test_rest_day_cannot_start_a_workout_session(): void
    {
        $draft = $this->draft(); $doc = $this->document($draft); $doc['days'][] = ['name' => 'Rest', 'is_rest_day' => true, 'exercises' => []];
        $draft = $this->data($this->putJson($this->url('versions/'.$draft['id']), $doc)->assertOk()); $v = $this->data($this->publish($draft)->assertOk());
        $this->postJson($this->url('versions/'.$v['id'].'/activate'), ['revision' => $v['revision']])->assertOk();
        $input = $this->input($v); $input['day_position'] = 2;
        $row = $this->putJson($this->schedule(), $input)->assertOk()->json('data'); $this->loginAs($this->member);
        $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertConflict();
    }
    public function test_time_set_accepts_duration_and_rejects_reps(): void
    {
        $draft = $this->draft(); $doc = $this->document($draft);
        $doc['days'][0]['exercises'][0]['sets'] = [['target_type' => 'time', 'duration_seconds' => 30, 'rest_seconds' => 60]];
        $draft = $this->data($this->putJson($this->url('versions/'.$draft['id']), $doc)->assertOk()); $v = $this->data($this->publish($draft)->assertOk());
        $this->postJson($this->url('versions/'.$v['id'].'/activate'), ['revision' => $v['revision']])->assertOk();
        $row = $this->ready($v); $this->loginAs($this->member);
        $s = $this->postJson($this->sessions(), ['schedule_id' => $row['id'], 'schedule_revision' => 1])->assertOk()->json('data');
        $this->putJson($this->recordUrl($s), $this->performance())->assertUnprocessable();
        $this->putJson($this->recordUrl($s), ['revision' => 1, 'status' => 'completed', 'duration_seconds' => 35])->assertOk()->assertJsonPath('data.sets.0.duration_seconds', 35);
    }
}
