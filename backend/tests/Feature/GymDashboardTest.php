<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\WorkoutFeedback;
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

class GymDashboardTest extends TestCase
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

    private function closedSession(bool $abandon = false): array
    {
        $s = $this->started();
        if ($abandon) { return $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 1])->assertOk()->json('data'); }
        $this->putJson($this->recordUrl($s), $this->performance())->assertOk();
        return $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2])->assertOk()->json('data');
    }
    private function feedback(array $s): string { return $this->sessions($s['id'].'/feedback'); }
    private function staffFeedback(array $s, ?GymMembership $member = null): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/members/'.($member ?? $this->member)->id.'/sessions/'.$s['id'].'/feedback';
    }
    private function queueUrl(string $query = ''): string { return '/api/v1/gyms/'.$this->gym->id.'/session-feedback'.$query; }
    private function feedbackInput(int $revision = 0): array
    {
        return ['revision' => $revision, 'difficulty' => 'about_right', 'effort' => 7, 'needs_help' => false, 'comment' => 'Good session'];
    }
    private function submitted(): array
    {
        $s = $this->closedSession(); $this->putJson($this->feedback($s), $this->feedbackInput())->assertOk(); return $s;
    }

    private function memberDash(): string { return '/api/v1/gyms/'.$this->gym->id.'/my-dashboard'; }
    private function staffDash(): string { return '/api/v1/gyms/'.$this->gym->id.'/staff-dashboard'; }
    public function test_member_without_plan_receives_empty_dashboard(): void
    {
        $this->loginAs($this->member); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.plan', null)->assertJsonPath('data.active_session', null)
            ->assertJsonPath('data.today_workout.state', 'unscheduled')->assertJsonPath('data.feedback.pending_count', 0)->assertJsonCount(7, 'data.progress_last_7_days.data.daily');
    }
    public function test_active_plan_header_has_own_version_and_review_flag(): void
    {
        $v = $this->active(); $this->loginAs($this->member); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.plan.version_id', $v['id'])
            ->assertJsonPath('data.plan.name', 'Approved Routine')->assertJsonPath('data.plan.requires_review', false)->assertJsonMissingPath('data.plan.days');
    }
    public function test_today_workout_is_compact_preview_without_sets(): void
    {
        $row = $this->ready(); $this->loginAs($this->member); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.today_workout.state', 'workout')
            ->assertJsonPath('data.today_workout.schedule.id', $row['id'])->assertJsonPath('data.today_workout.day.exercise_count', 1)->assertJsonMissingPath('data.today_workout.day.exercises');
    }
    public function test_active_session_is_returned_for_resume(): void
    {
        $s = $this->started(); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.active_session.id', $s['id'])
            ->assertJsonPath('data.active_session.status', 'in_progress')->assertJsonMissingPath('data.active_session.workout');
    }
    public function test_completed_today_counts_in_last_seven_days(): void
    {
        $this->closedSession(); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.active_session', null)
            ->assertJsonPath('data.progress_last_7_days.from', '2026-10-16')->assertJsonPath('data.progress_last_7_days.to', '2026-10-22')
            ->assertJsonPath('data.progress_last_7_days.data.sessions.completed', 1)->assertJsonPath('data.progress_last_7_days.data.performance.total_reps', 10);
    }
    public function test_abandoned_session_counts_separately_without_completed_actuals(): void
    {
        $this->closedSession(true); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.progress_last_7_days.data.sessions.abandoned', 1)
            ->assertJsonPath('data.progress_last_7_days.data.performance.completed_sets', 0)->assertJsonPath('data.active_session', null);
    }
    public function test_member_feedback_counts_and_recent_items_omit_text(): void
    {
        $this->submitted(); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.feedback.pending_count', 1)->assertJsonPath('data.feedback.reviewed_count', 0)
            ->assertJsonCount(1, 'data.feedback.recent')->assertJsonMissingPath('data.feedback.recent.0.comment')->assertJsonMissingPath('data.feedback.recent.0.reply');
    }
    public function test_review_updates_member_counts_and_staff_pending_count(): void
    {
        $s = $this->submitted(); $this->loginAs($this->owner);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'We will discuss next session.'])->assertOk();
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.feedback.pending_count', 0); $this->loginAs($this->member);
        $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.feedback.pending_count', 0)->assertJsonPath('data.feedback.reviewed_count', 1);
    }
    public function test_other_member_query_cannot_select_original_member_dashboard(): void
    {
        $this->submitted(); $this->loginAs($this->person('member'));
        $this->getJson($this->memberDash().'?member_id='.$this->member->id)->assertOk()->assertJsonPath('data.plan', null)
            ->assertJsonPath('data.feedback.pending_count', 0)->assertJsonPath('data.progress_last_7_days.data.started_sessions', 0);
    }
    public function test_owner_dashboard_counts_all_active_members(): void
    {
        $this->person('member'); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.scope', 'gym_members')
            ->assertJsonPath('data.members.active_count', 2)->assertJsonPath('data.members.with_active_plan', 0)->assertJsonPath('data.members.without_active_plan', 2);
    }
    public function test_active_plan_coverage_changes_on_deactivation(): void
    {
        $v = $this->active(); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.with_active_plan', 1)->assertJsonPath('data.members.without_active_plan', 0);
        $this->postJson($this->url('deactivate'), ['revision' => $v['revision']])->assertOk();
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.with_active_plan', 0);
    }
    public function test_trainer_only_counts_current_assigned_members(): void
    {
        $this->person('member'); $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.scope', 'assigned_members')->assertJsonPath('data.members.active_count', 0);
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.active_count', 1); $link->delete();
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.active_count', 0);
    }
    public function test_staff_today_sessions_follow_lifecycle(): void
    {
        $s = $this->started(); $this->loginAs($this->owner);
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.today_activity.sessions.in_progress', 1)
            ->assertJsonPath('data.today_activity.recent_sessions.0.member_id', $this->member->id)->assertJsonMissingPath('data.today_activity.recent_sessions.0.workout');
        $this->loginAs($this->member); $this->putJson($this->recordUrl($s), $this->performance())->assertOk(); $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2])->assertOk();
        $this->loginAs($this->owner); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.today_activity.sessions.in_progress', 0)->assertJsonPath('data.today_activity.sessions.completed', 1);
    }
    public function test_cancelled_schedule_is_excluded_from_staff_today_count(): void
    {
        $this->ready(); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.today_activity.scheduled_dates', 1);
        $this->deleteJson($this->schedule(), ['revision' => 1])->assertOk(); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.today_activity.scheduled_dates', 0);
    }
    public function test_trainer_cannot_see_unassigned_feedback_or_sessions(): void
    {
        $this->submitted(); $this->loginAs($this->person('trainer'));
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.feedback.pending_count', 0)->assertJsonCount(0, 'data.feedback.next_to_review')
            ->assertJsonPath('data.today_activity.sessions.completed', 0)->assertJsonCount(0, 'data.today_activity.recent_sessions');
    }
    public function test_staff_help_count_and_review_preview_are_scoped(): void
    {
        $s = $this->submitted(); $input = $this->feedbackInput(1); $input['needs_help'] = true; $input['comment'] = 'Please follow up';
        $this->putJson($this->feedback($s), $input)->assertOk(); $this->loginAs($this->owner);
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.feedback.pending_count', 1)->assertJsonPath('data.feedback.needs_help_count', 1)
            ->assertJsonPath('data.feedback.next_to_review.0.session_id', $s['id'])->assertJsonMissingPath('data.feedback.next_to_review.0.comment');
    }
    public function test_inactive_member_is_excluded_from_staff_counts_and_feedback(): void
    {
        $this->submitted(); $this->member->update(['status' => 'inactive']); $this->loginAs($this->owner);
        $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.active_count', 0)->assertJsonPath('data.feedback.pending_count', 0)
            ->assertJsonPath('data.today_activity.sessions.completed', 0);
    }
    public function test_inactive_account_is_excluded_from_staff_member_count(): void
    {
        $this->member->user->forceFill(['is_active' => false])->save(); $this->getJson($this->staffDash())->assertOk()->assertJsonPath('data.members.active_count', 0);
    }
    public function test_member_cannot_use_staff_dashboard_and_staff_without_member_role_cannot_use_member_dashboard(): void
    {
        $this->getJson($this->memberDash())->assertForbidden(); $this->loginAs($this->member); $this->getJson($this->staffDash())->assertForbidden();
    }
    public function test_suspended_gym_and_inactive_membership_block_dashboard(): void
    {
        $this->gym->forceFill(['status' => 'suspended'])->save(); $this->getJson($this->staffDash())->assertForbidden();
        $this->gym->forceFill(['status' => 'active'])->save(); $this->loginAs($this->member); $this->member->update(['status' => 'inactive']); $this->getJson($this->memberDash())->assertNotFound();
    }
    public function test_foreign_gym_dashboard_is_not_found(): void
    {
        $other = Gym::factory()->create(); $this->getJson('/api/v1/gyms/'.$other->id.'/staff-dashboard')->assertNotFound();
    }
    public function test_dashboard_date_uses_gym_timezone_and_retains_older_active_session(): void
    {
        $s = $this->started(); \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-22 20:00:00', 'UTC'));
        $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.today', '2026-10-23')->assertJsonPath('data.today_workout.state', 'unscheduled')
            ->assertJsonPath('data.active_session.id', $s['id'])->assertJsonPath('data.active_session.date', '2026-10-22');
    }
    public function test_new_restriction_sets_review_flag_and_hides_workout_preview(): void
    {
        $v = $this->active(); $this->ready($v); $id = $v['document']['days'][0]['exercises'][0]['exercise_id'];
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $id, 'reason' => 'Review required', 'created_by' => $this->owner->user_id]);
        $this->loginAs($this->member); $this->getJson($this->memberDash())->assertOk()->assertJsonPath('data.plan.requires_review', true)
            ->assertJsonPath('data.today_workout.state', 'requires_review')->assertJsonPath('data.today_workout.day', null)->assertDontSee('Review required');
    }
    public function test_dashboard_reads_do_not_change_session_and_guest_is_unauthorized(): void
    {
        $s = $this->started(); $this->getJson($this->memberDash())->assertOk(); $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.sets.0.status', 'pending');
        $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', ''); $this->getJson($this->memberDash())->assertUnauthorized(); $this->getJson($this->staffDash())->assertUnauthorized();
    }
}
