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

class WeeklyScheduleTest extends TestCase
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

    private function patternUrl(bool $preview = false, ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/members/'.($member ?? $this->member)->id.'/schedule-patterns'.($preview ? '/preview' : '');
    }
    private function batchInput(array $version): array
    {
        return ['from' => '2026-10-22', 'to' => '2026-10-28', 'version_id' => $version['id'], 'notes' => 'Bring water',
            'pattern' => [['weekday' => 1, 'day_position' => 1], ['weekday' => 3, 'day_position' => 1], ['weekday' => 5, 'day_position' => 1]]];
    }
    public function test_preview_maps_iso_weekdays_without_creating_rows(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk()->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.dates.0.date', '2026-10-23')->assertJsonPath('data.dates.1.date', '2026-10-26')->assertJsonPath('data.dates.2.date', '2026-10-28')
            ->assertJsonPath('data.can_create', true)->assertJsonCount(0, 'data.conflicts'); $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_create_generates_independent_revision_one_schedules(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(), $this->batchInput($v))->assertCreated()->assertJsonPath('data.created_count', 3)
            ->assertJsonPath('data.schedules.0.revision', 1)->assertJsonPath('data.schedules.0.notes', 'Bring water'); $this->assertDatabaseCount('workout_schedules', 3);
    }
    public function test_member_calendar_and_date_delivery_use_bulk_created_rows(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(), $this->batchInput($v))->assertCreated(); $this->loginAs($this->member);
        $this->getJson($this->myWorkout('calendar').'?from=2026-10-22&to=2026-10-28')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson($this->myWorkout('2026-10-23'))->assertOk()->assertJsonPath('data.state', 'workout');
    }
    public function test_duplicate_create_conflicts_without_duplicate_rows(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $this->postJson($this->patternUrl(), $input)->assertCreated();
        $this->postJson($this->patternUrl(), $input)->assertConflict(); $this->assertDatabaseCount('workout_schedules', 3);
    }
    public function test_conflict_preview_and_commit_preserve_all_existing_dates(): void
    {
        $v = $this->active(); $this->putJson($this->schedule('2026-10-26'), $this->input($v))->assertOk();
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk()->assertJsonPath('data.can_create', false)->assertJsonPath('data.conflicts.0.date', '2026-10-26');
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertConflict(); $this->assertDatabaseCount('workout_schedules', 1);
        $this->assertDatabaseMissing('workout_schedules', ['workout_date' => '2026-10-23']);
    }
    public function test_cancelled_row_is_also_a_conflict_and_not_reopened(): void
    {
        $v = $this->active(); $this->putJson($this->schedule('2026-10-23'), $this->input($v))->assertOk();
        $this->deleteJson($this->schedule('2026-10-23'), ['revision' => 1])->assertOk();
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk()->assertJsonPath('data.conflicts.0.status', 'cancelled');
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertConflict(); $this->assertDatabaseHas('workout_schedules', ['status' => 'cancelled', 'revision' => 2]);
    }
    public function test_existing_unmapped_weekday_does_not_conflict(): void
    {
        $v = $this->active(); $this->putJson($this->schedule(), $this->input($v))->assertOk();
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertCreated(); $this->assertDatabaseCount('workout_schedules', 4);
    }
    public function test_new_conflict_after_preview_is_rechecked_at_commit(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk()->assertJsonPath('data.can_create', true);
        $this->putJson($this->schedule('2026-10-23'), $this->input($v))->assertOk();
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertConflict(); $this->assertDatabaseCount('workout_schedules', 1);
    }
    public function test_past_date_range_is_rejected(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $input['from'] = '2026-10-21';
        $this->postJson($this->patternUrl(true), $input)->assertConflict(); $this->postJson($this->patternUrl(), $input)->assertConflict(); $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_invalid_reversed_and_more_than_thirty_one_day_ranges_are_rejected(): void
    {
        $v = $this->active();
        foreach ([['from' => '2026-02-30'], ['to' => '2026-10-21'], ['to' => '2026-11-22']] as $change) {
            $this->postJson($this->patternUrl(), array_replace($this->batchInput($v), $change))->assertUnprocessable();
        }
        $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_duplicate_weekdays_and_out_of_range_values_are_rejected(): void
    {
        $v = $this->active();
        foreach ([[['weekday' => 1, 'day_position' => 1], ['weekday' => 1, 'day_position' => 1]], [['weekday' => 0, 'day_position' => 1]], [['weekday' => 8, 'day_position' => 1]], []] as $pattern) {
            $input = $this->batchInput($v); $input['pattern'] = $pattern; $this->postJson($this->patternUrl(), $input)->assertUnprocessable();
        }
    }
    public function test_missing_day_position_rejects_entire_batch(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $input['pattern'][2]['day_position'] = 2;
        $this->postJson($this->patternUrl(), $input)->assertUnprocessable(); $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_no_matching_weekday_is_not_a_silent_empty_batch(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $input['to'] = $input['from'];
        $this->postJson($this->patternUrl(true), $input)->assertUnprocessable(); $this->postJson($this->patternUrl(), $input)->assertUnprocessable();
    }
    public function test_plan_deactivation_after_preview_blocks_commit(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk();
        $this->postJson($this->url('deactivate'), ['revision' => $v['revision']])->assertOk();
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertConflict(); $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_new_member_restriction_after_preview_blocks_batch(): void
    {
        $v = $this->active(); $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk();
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $v['document']['days'][0]['exercises'][0]['exercise_id'], 'reason' => 'Review', 'created_by' => $this->owner->user_id]);
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertUnprocessable(); $this->assertDatabaseCount('workout_schedules', 0);
    }
    public function test_member_cannot_preview_or_create_staff_pattern(): void
    {
        $v = $this->active(); $this->loginAs($this->member);
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertForbidden(); $this->postJson($this->patternUrl(), $this->batchInput($v))->assertForbidden();
    }
    public function test_assigned_trainer_can_preview_and_reassignment_revokes_commit(): void
    {
        $v = $this->active(); $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertNotFound();
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertOk(); $link->delete();
        $this->postJson($this->patternUrl(), $this->batchInput($v))->assertNotFound();
    }
    public function test_cross_gym_member_is_not_found(): void
    {
        $v = $this->active(); $other = $this->person('member', Gym::factory()->create());
        $this->postJson($this->patternUrl(true, $other), $this->batchInput($v))->assertNotFound();
    }
    public function test_nested_injection_is_rejected_and_top_level_identity_is_ignored(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $input['pattern'][0]['gym_id'] = 999;
        $this->postJson($this->patternUrl(), $input)->assertUnprocessable();
        $this->postJson($this->patternUrl(), $this->batchInput($v) + ['member_id' => $this->owner->id, 'status' => 'cancelled'])->assertCreated()
            ->assertJsonPath('data.schedules.0.status', 'scheduled');
        $this->assertDatabaseHas('workout_schedules', ['member_id' => $this->member->id, 'gym_id' => $this->gym->id]);
    }
    public function test_rest_day_can_be_explicitly_mapped(): void
    {
        $draft = $this->draft(); $doc = $this->document($draft); $doc['days'][] = ['name' => 'Rest', 'is_rest_day' => true, 'exercises' => []];
        $draft = $this->data($this->putJson($this->url('versions/'.$draft['id']), $doc)->assertOk()); $v = $this->data($this->publish($draft)->assertOk());
        $this->postJson($this->url('versions/'.$v['id'].'/activate'), ['revision' => $v['revision']])->assertOk();
        $input = $this->batchInput($v); $input['to'] = $input['from']; $input['pattern'] = [['weekday' => 4, 'day_position' => 2]];
        $this->postJson($this->patternUrl(true), $input)->assertOk()->assertJsonPath('data.dates.0.is_rest_day', true);
        $this->postJson($this->patternUrl(), $input)->assertCreated(); $this->loginAs($this->member); $this->getJson($this->myWorkout())->assertOk()->assertJsonPath('data.state', 'rest_day');
    }
    public function test_full_thirty_one_day_window_is_bounded_and_supported(): void
    {
        $v = $this->active(); $input = $this->batchInput($v); $input['to'] = '2026-11-21';
        $input['pattern'] = array_map(fn ($weekday) => ['weekday' => $weekday, 'day_position' => 1], range(1, 7));
        $this->postJson($this->patternUrl(), $input)->assertCreated()->assertJsonPath('data.created_count', 31); $this->assertDatabaseCount('workout_schedules', 31);
    }
    public function test_inactive_member_suspended_gym_and_guest_are_blocked(): void
    {
        $v = $this->active(); $this->member->update(['status' => 'inactive']); $this->postJson($this->patternUrl(), $this->batchInput($v))->assertUnprocessable();
        $this->member->update(['status' => 'active']); $this->gym->forceFill(['status' => 'suspended'])->save(); $this->postJson($this->patternUrl(), $this->batchInput($v))->assertForbidden();
        $this->gym->forceFill(['status' => 'active'])->save(); $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', '');
        $this->postJson($this->patternUrl(true), $this->batchInput($v))->assertUnauthorized();
    }
}
