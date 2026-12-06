<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\WorkoutSession;
use App\Models\WorkoutSchedule;
use App\Models\GymExerciseAlternative;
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

class WorkoutProgressTest extends TestCase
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
        $this->owner = $this->person('owner');
        $this->member = $this->person('member');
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
        $this->app['auth']->forgetGuards();
        $this->withToken($membership->user->createToken('plan-test')->plainTextToken);
    }

    private function url(string $suffix = '', ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/members/' . ($member ?? $this->member)->id . '/plan' . ($suffix === '' ? '' : '/' . $suffix);
    }

    private function mine(string $suffix = ''): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/my-plan' . $suffix;
    }

    private function exercise(): GymExercise
    {
        $name = 'Exercise ' . bin2hex(random_bytes(4));

        return GymExercise::create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'name_key' => mb_strtolower($name),
            'primary_muscle' => 'chest',
            'secondary_muscles' => [],
            'exercise_type' => 'strength',
            'difficulty' => 'beginner',
            'instructions' => 'Original approved instructions',
            'coaching_cues' => [],
            'status' => 'active'
        ]);
    }

    private function template(?GymExercise $exercise = null): WorkoutTemplate
    {
        $service = app(WorkoutTemplateService::class);
        $template = $service->create($this->gym, $this->owner->user, ['name' => 'Approved Routine']);
        $template = $service->replace($this->gym, $this->owner->user, $template->id, 1, [[
            'name' => 'Day 1',
            'exercises' => [['exercise_id' => ($exercise ?? $this->exercise())->id, 'sets' => [[
                'target_type' => 'reps',
                'reps_min' => 8,
                'reps_max' => 12,
                'weight' => 5,
                'weight_unit' => 'kg',
                'weight_mode' => 'per_hand',
                'rest_seconds' => 60,
            ]]]],
        ]]);

        return $service->publish($this->gym, $this->owner->user, $template->id, $template->revision);
    }

    private function data($response): array
    {
        return $response->json('data') + ['revision' => $response->json('meta.plan_revision')];
    }

    private function draft(?WorkoutTemplate $template = null): array
    {
        return $this->data($this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => ($template ?? $this->template())->id])->assertCreated());
    }

    private function publish(array $version)
    {
        return $this->postJson($this->url('versions/' . $version['id'] . '/publish'), ['revision' => $version['revision']]);
    }

    private function active(?WorkoutTemplate $template = null): array
    {
        $version = $this->data($this->publish($this->draft($template))->assertOk());
        $response = $this->postJson($this->url('versions/' . $version['id'] . '/activate'), ['revision' => $version['revision']])->assertOk();
        $version['revision'] = $response->json('data.revision');

        return $version;
    }

    private function document(array $version): array
    {
        return $version['document'] + ['revision' => $version['revision']];
    }


    protected function tearDown(): void
    {
        \Carbon\CarbonImmutable::setTestNow();
        parent::tearDown();
    }
    private function schedule(string $date = '2026-10-22', ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/members/' . ($member ?? $this->member)->id . '/schedule' . ($date === '' ? '' : '/' . $date);
    }
    private function myWorkout(string $suffix = 'today'): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/my-workouts/' . $suffix;
    }
    private function input(array $version, int $revision = 0): array
    {
        return ['version_id' => $version['id'], 'day_position' => 1, 'revision' => $revision, 'notes' => 'Bring water'];
    }

    private function sessions(string $suffix = ''): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/my-sessions' . ($suffix === '' ? '' : '/' . $suffix);
    }
    private function ready(?array $version = null, string $date = '2026-10-22'): array
    {
        $version ??= $this->active();
        $row = $this->putJson($this->schedule($date), $this->input($version))->assertOk()->json('data');
        return $row;
    }
    private function started(): array
    {
        $schedule = $this->ready();
        $this->loginAs($this->member);
        return $this->postJson($this->sessions(), ['schedule_id' => $schedule['id'], 'schedule_revision' => $schedule['revision']])->assertOk()->json('data');
    }
    private function recordUrl(array $session, int $exercise = 1, int $set = 1): string
    {
        return $this->sessions($session['id'] . '/exercises/' . $exercise . '/sets/' . $set);
    }
    private function performance(int $revision = 1): array
    {
        return ['revision' => $revision, 'status' => 'completed', 'reps' => 10, 'weight' => 7.5, 'weight_unit' => 'kg', 'weight_mode' => 'per_hand'];
    }

    private ?array $reportVersion = null;
    private function progress(string $suffix = '', string $query = ''): string
    {
        return '/api/v1/gyms/' . $this->gym->id . '/my-progress' . ($suffix === '' ? '' : '/' . $suffix) . $query;
    }
    private function actual(array $overrides = []): array
    {
        return array_replace([
            'exercise_position' => 1,
            'set_position' => 1,
            'status' => 'completed',
            'reps' => 10,
            'duration_seconds' => null,
            'weight' => '5.00',
            'weight_unit' => 'kg',
            'weight_mode' => 'total',
            'notes' => null
        ], $overrides);
    }
    private function seedSession(string $date = '2026-10-20', string $status = 'completed', ?array $rows = null): WorkoutSession
    {
        $this->reportVersion ??= $this->active();
        $v = $this->reportVersion;
        $schedule = WorkoutSchedule::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'workout_date' => $date, 'version_id' => $v['id'], 'day_position' => 1, 'revision' => 1, 'status' => 'scheduled']);
        $rows ??= [$this->actual()];
        $workout = ['version_id' => $v['id'], 'version_no' => 1, 'plan_name' => 'Approved Routine', 'day' => $v['snapshot']['days'][0]];
        foreach ($rows as $i => &$row) {
            $row['set_position'] = $i + 1;
        }
        unset($row);
        $base = $workout['day']['exercises'][0]['sets'][0];
        $workout['day']['exercises'][0]['sets'] = array_map(fn($row) => array_replace($base, ['target_type' => isset($row['duration_seconds']) ? 'time' : 'reps']), $rows);
        return WorkoutSession::create([
            'gym_id' => $this->gym->id,
            'member_id' => $this->member->id,
            'schedule_id' => $schedule->id,
            'version_id' => $v['id'],
            'schedule_revision' => 1,
            'workout_date' => $date,
            'timezone' => $this->gym->timezone,
            'status' => $status,
            'active_slot' => $status === 'in_progress' ? 1 : null,
            'revision' => 1,
            'workout_snapshot' => $workout,
            'set_results' => $rows,
            'started_at' => $date . ' 10:00:00',
            'ended_at' => $status === 'in_progress' ? null : $date . ' 11:00:00'
        ]);
    }
    private function exerciseId(WorkoutSession $s): int
    {
        return $s->workout_snapshot['day']['exercises'][0]['exercise_id'];
    }
    public function test_empty_summary_has_zero_counts_and_thirty_daily_rows(): void
    {
        $this->loginAs($this->member);
        $this->getJson($this->progress())->assertOk()->assertJsonPath('data.started_sessions', 0)
            ->assertJsonPath('data.performance.completed_sets', 0)->assertJsonCount(30, 'data.daily')->assertJsonPath('meta.from', '2026-09-23')->assertJsonPath('meta.to', '2026-10-22');
    }
    public function test_summary_separates_session_statuses(): void
    {
        $this->seedSession();
        $this->seedSession('2026-10-21', 'abandoned');
        $this->seedSession('2026-10-22', 'in_progress');
        $this->loginAs($this->member);
        $this->getJson($this->progress())->assertOk()->assertJsonPath('data.sessions.completed', 1)->assertJsonPath('data.sessions.abandoned', 1)
            ->assertJsonPath('data.sessions.in_progress', 1)->assertJsonPath('data.started_sessions', 3)->assertJsonPath('data.performance.completed_sets', 1);
    }
    public function test_abandoned_and_in_progress_actuals_do_not_count_as_progress(): void
    {
        $s = $this->seedSession('2026-10-20', 'abandoned');
        $this->seedSession('2026-10-21', 'in_progress');
        $this->loginAs($this->member);
        $this->getJson($this->progress())->assertOk()->assertJsonPath('data.performance.total_reps', 0);
        $this->getJson($this->progress('exercises'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertNotFound();
    }
    public function test_date_range_is_inclusive_and_filters_records(): void
    {
        $this->seedSession('2026-10-19');
        $this->seedSession('2026-10-20');
        $this->seedSession('2026-10-21');
        $this->loginAs($this->member);
        $this->getJson($this->progress('', '?from=2026-10-20&to=2026-10-21'))->assertOk()->assertJsonPath('data.sessions.completed', 2)->assertJsonCount(2, 'data.daily');
    }
    public function test_invalid_reversed_oversized_and_future_ranges_are_rejected(): void
    {
        $this->loginAs($this->member);
        foreach (['from=bad', 'from=2026-10-22&to=2026-10-20', 'from=2025-01-01&to=2026-10-22', 'to=2026-10-23', 'from=2026-02-30'] as $query) {
            $this->getJson($this->progress('', '?' . $query))->assertUnprocessable();
        }
    }
    public function test_exercise_detail_returns_actual_reps_load_and_frozen_name(): void
    {
        $s = $this->seedSession();
        $id = $this->exerciseId($s);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $id))->assertOk()->assertJsonPath('data.performance.total_reps', 10)
            ->assertJsonPath('data.performance.loads.0.max_recorded_weight', '5.00')->assertJsonPath('data.performance.loads.0.load_reps', '50.00')->assertJsonPath('meta.total', 1);
    }
    public function test_units_and_load_bases_are_separate_buckets(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(), $this->actual(['weight_unit' => 'lb', 'weight' => '20.00']), $this->actual(['weight_mode' => 'per_hand', 'weight' => '7.50'])]);
        $this->loginAs($this->member);
        $r = $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonCount(3, 'data.performance.loads');
        $buckets = collect($r->json('data.performance.loads'))->keyBy(fn($b) => $b['unit'] . ':' . $b['mode']);
        $this->assertSame('75.00', $buckets['kg:per_hand']['load_reps']);
        $this->assertSame('200.00', $buckets['lb:total']['load_reps']);
    }
    public function test_assistance_does_not_produce_load_reps_volume(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(['weight_mode' => 'assistance'])]);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonPath('data.performance.loads.0.load_reps', null)->assertJsonPath('data.performance.loads.0.mode', 'assistance');
    }
    public function test_bodyweight_and_unrecorded_load_are_distinct(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(['weight' => null, 'weight_unit' => null, 'weight_mode' => 'bodyweight']), $this->actual(['weight' => null, 'weight_unit' => null, 'weight_mode' => null])]);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonPath('data.performance.bodyweight_sets', 1)->assertJsonPath('data.performance.unrecorded_load_sets', 1)->assertJsonCount(0, 'data.performance.loads');
    }
    public function test_decimal_load_reps_uses_exact_cents_accumulation(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(['weight' => '0.10', 'reps' => 3]), $this->actual(['weight' => '0.20', 'reps' => 3])]);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonPath('data.performance.loads.0.load_reps', '0.90');
    }
    public function test_time_sets_count_duration_and_have_no_repetition_volume(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(['reps' => null, 'duration_seconds' => 35])]);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonPath('data.performance.total_duration_seconds', 35)
            ->assertJsonPath('data.performance.total_reps', 0)->assertJsonPath('data.performance.loads.0.load_reps', null);
    }
    public function test_skipped_sets_are_separate_from_completed_actuals(): void
    {
        $s = $this->seedSession('2026-10-20', 'completed', [$this->actual(), $this->actual(['status' => 'skipped', 'reps' => null, 'weight' => null, 'weight_unit' => null, 'weight_mode' => null, 'notes' => 'Skipped'])]);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertJsonPath('data.performance.completed_sets', 1)->assertJsonPath('data.performance.skipped_sets', 1)->assertJsonPath('data.performance.total_reps', 10);
    }
    public function test_catalogue_edits_and_archival_do_not_erase_history(): void
    {
        $s = $this->seedSession();
        $id = $this->exerciseId($s);
        $old = $s->workout_snapshot['day']['exercises'][0]['exercise']['name'];
        GymExercise::findOrFail($id)->update(['name' => 'Changed', 'status' => 'archived']);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $id))->assertOk()->assertJsonPath('data.name', $old);
    }
    public function test_unknown_exercise_returns_not_found_without_catalogue_lookup(): void
    {
        $e = $this->exercise();
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $e->id))->assertNotFound();
    }
    public function test_member_identity_query_cannot_read_someone_elses_progress(): void
    {
        $s = $this->seedSession();
        $this->loginAs($this->person('member'));
        $this->getJson($this->progress('', '?member_id=' . $this->member->id))->assertOk()->assertJsonPath('data.started_sessions', 0);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertNotFound();
    }
    public function test_owner_can_read_staff_progress_but_nonmember_cannot_use_member_route(): void
    {
        $this->seedSession();
        $path = '/api/v1/gyms/' . $this->gym->id . '/members/' . $this->member->id . '/progress';
        $this->getJson($path)->assertOk()->assertJsonPath('data.sessions.completed', 1);
        $this->getJson($path . '/exercises')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->progress())->assertForbidden();
    }
    public function test_trainer_requires_current_assignment_for_reports(): void
    {
        $s = $this->seedSession();
        $trainer = $this->person('trainer');
        $this->loginAs($trainer);
        $path = '/api/v1/gyms/' . $this->gym->id . '/members/' . $this->member->id . '/progress';
        $this->getJson($path)->assertNotFound();
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->getJson($path . '/exercises/' . $this->exerciseId($s))->assertOk();
        $link->delete();
        $this->getJson($path)->assertNotFound();
    }
    public function test_cross_gym_member_reports_are_not_found(): void
    {
        $other = $this->person('member', Gym::factory()->create());
        $this->getJson('/api/v1/gyms/' . $this->gym->id . '/members/' . $other->id . '/progress')->assertNotFound();
    }
    public function test_suspended_gym_and_inactive_member_block_reports(): void
    {
        $this->loginAs($this->member);
        $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->getJson($this->progress())->assertForbidden();
        $this->gym->forceFill(['status' => 'active'])->save();
        $this->member->update(['status' => 'inactive']);
        $this->getJson($this->progress())->assertNotFound();
    }
    public function test_exercise_series_is_paginated_after_matching_sessions(): void
    {
        $s = null;
        for ($i = 1; $i <= 21; $i++) {
            $s = $this->seedSession('2026-10-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s), '?page=2'))->assertOk()->assertJsonCount(1, 'data.series')
            ->assertJsonPath('meta.total', 21)->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.series.0.date', '2026-10-01')->assertJsonPath('data.performance.completed_sets', 21);
    }
    public function test_daily_series_is_ascending_and_zero_filled(): void
    {
        $this->seedSession('2026-10-20');
        $this->loginAs($this->member);
        $this->getJson($this->progress('', '?from=2026-10-19&to=2026-10-21'))->assertOk()->assertJsonPath('data.daily.0.date', '2026-10-19')
            ->assertJsonPath('data.daily.0.completed_sessions', 0)->assertJsonPath('data.daily.1.completed_sessions', 1)->assertJsonPath('data.daily.2.completed_sets', 0);
    }
    public function test_completed_substitution_is_attributed_to_selected_exercise(): void
    {
        $s = $this->started();
        $source = $s['workout']['day']['exercises'][0]['exercise_id'];
        $target = $this->exercise();
        GymExerciseAlternative::create(['gym_id' => $this->gym->id, 'exercise_id' => $source, 'alternative_id' => $target->id, 'priority' => 1, 'approved_by' => $this->owner->user_id, 'approved_at' => now()]);
        $this->putJson($this->sessions($s['id'] . '/exercises/1/alternative'), ['revision' => 1, 'alternative_id' => $target->id, 'reason' => 'equipment_busy'])->assertOk();
        $this->putJson($this->recordUrl($s), $this->performance(2))->assertOk();
        $this->postJson($this->sessions($s['id'] . '/complete'), ['revision' => 3])->assertOk();
        $this->getJson($this->progress('exercises/' . $target->id))->assertOk()->assertJsonPath('data.performance.total_reps', 10);
        $this->getJson($this->progress('exercises/' . $source))->assertNotFound();
    }
    public function test_report_omits_notes_private_media_and_snapshots(): void
    {
        $s = $this->seedSession();
        $s->update(['notes' => 'Private session note']);
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/' . $this->exerciseId($s)))->assertOk()->assertDontSee('Private session note')->assertJsonMissingPath('data.workout')->assertJsonMissingPath('data.sets');
    }
    public function test_reading_reports_does_not_modify_workout_records(): void
    {
        $s = $this->seedSession();
        $s->refresh();
        $before = $s->getRawOriginal();
        $this->loginAs($this->member);
        $this->getJson($this->progress())->assertOk();
        $this->getJson($this->progress('exercises'))->assertOk();
        $this->assertSame($before, $s->fresh()->getRawOriginal());
        $this->assertDatabaseCount('workout_sessions', 1);
    }
    public function test_default_dates_use_gym_timezone_across_utc_midnight(): void
    {
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-22 20:00:00', 'UTC'));
        $this->loginAs($this->member);
        $this->getJson($this->progress())->assertOk()->assertJsonPath('meta.to', '2026-10-23')->assertJsonPath('meta.timezone', 'Asia/Colombo');
    }
    public function test_guest_and_invalid_pagination_are_rejected(): void
    {
        $this->loginAs($this->member);
        $this->getJson($this->progress('exercises/1', '?page=0'))->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '');
        $this->getJson($this->progress())->assertUnauthorized();
    }
}
