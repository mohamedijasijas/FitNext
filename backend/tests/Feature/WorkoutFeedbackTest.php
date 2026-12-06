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

class WorkoutFeedbackTest extends TestCase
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
    public function test_member_submits_feedback_after_completed_session(): void
    {
        $s = $this->closedSession(); $this->putJson($this->feedback($s), $this->feedbackInput())->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.revision', 1)->assertJsonPath('data.effort', 7)->assertJsonPath('data.needs_help', false);
        $this->assertDatabaseCount('workout_feedback', 1);
    }
    public function test_abandoned_session_accepts_feedback(): void
    {
        $s = $this->closedSession(true); $this->putJson($this->feedback($s), $this->feedbackInput())->assertOk();
    }
    public function test_in_progress_session_cannot_submit_feedback(): void
    {
        $s = $this->started(); $this->putJson($this->feedback($s), $this->feedbackInput())->assertConflict(); $this->assertDatabaseCount('workout_feedback', 0);
    }
    public function test_read_before_submission_returns_null_for_existing_own_session(): void
    {
        $s = $this->closedSession(); $this->getJson($this->feedback($s))->assertOk()->assertJsonPath('data', null);
        $this->getJson($this->sessions('999999/feedback'))->assertNotFound();
    }
    public function test_pending_feedback_update_requires_current_revision(): void
    {
        $s = $this->submitted(); $input = $this->feedbackInput(1); $input['comment'] = 'Updated comment';
        $this->putJson($this->feedback($s), $input)->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.comment', 'Updated comment');
        $this->putJson($this->feedback($s), $input)->assertConflict(); $this->assertDatabaseCount('workout_feedback', 1);
    }
    public function test_duplicate_create_does_not_duplicate_feedback(): void
    {
        $s = $this->submitted(); $this->putJson($this->feedback($s), $this->feedbackInput())->assertConflict(); $this->assertDatabaseCount('workout_feedback', 1);
    }
    public function test_help_flag_requires_nonempty_comment(): void
    {
        $s = $this->closedSession(); $input = $this->feedbackInput(); $input['needs_help'] = true; $input['comment'] = ' ';
        $this->putJson($this->feedback($s), $input)->assertUnprocessable(); $input['comment'] = 'Please check this routine';
        $this->putJson($this->feedback($s), $input)->assertOk()->assertJsonPath('data.needs_help', true);
    }
    public function test_invalid_difficulty_effort_and_boolean_are_rejected(): void
    {
        $s = $this->closedSession();
        foreach ([['difficulty', 'unknown'], ['effort', 0], ['effort', 11], ['effort', 1.5], ['needs_help', 'yes'], ['comment', str_repeat('a', 3001)]] as [$key, $value]) {
            $input = $this->feedbackInput(); $input[$key] = $value; $this->putJson($this->feedback($s), $input)->assertUnprocessable();
        }
        $this->assertDatabaseCount('workout_feedback', 0);
    }
    public function test_member_cannot_inject_reviewer_status_or_identity(): void
    {
        $s = $this->closedSession(); $input = $this->feedbackInput() + ['status' => 'reviewed', 'reply' => 'Fake reply', 'reviewed_by' => $this->owner->user_id, 'member_id' => $this->owner->id];
        $this->putJson($this->feedback($s), $input)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.reply', null)->assertJsonPath('data.member_id', $this->member->id);
    }
    public function test_other_member_cannot_read_or_write_feedback(): void
    {
        $s = $this->submitted(); $this->loginAs($this->person('member'));
        $this->getJson($this->feedback($s))->assertNotFound(); $this->putJson($this->feedback($s), $this->feedbackInput(1))->assertNotFound();
    }
    public function test_owner_reviews_and_member_reads_reply(): void
    {
        $s = $this->submitted(); $this->loginAs($this->owner);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'We will discuss your routine next session.'])->assertOk()
            ->assertJsonPath('data.status', 'reviewed')->assertJsonPath('data.revision', 2)->assertJsonPath('data.reviewed_by', $this->owner->user_id);
        $this->loginAs($this->member); $this->getJson($this->feedback($s))->assertOk()->assertJsonPath('data.reply', 'We will discuss your routine next session.');
    }
    public function test_assigned_trainer_can_review_and_reassignment_revokes_access(): void
    {
        $s = $this->submitted(); $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->getJson($this->staffFeedback($s))->assertNotFound();
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'Reviewed together next session.'])->assertOk();
        $link->delete(); $this->getJson($this->staffFeedback($s))->assertNotFound();
    }
    public function test_member_cannot_use_staff_review_or_queue(): void
    {
        $s = $this->submitted(); $this->getJson($this->queueUrl())->assertForbidden();
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'Fake'])->assertForbidden();
    }
    public function test_review_rejects_stale_feedback_revision(): void
    {
        $s = $this->submitted(); $this->putJson($this->feedback($s), $this->feedbackInput(1))->assertOk(); $this->loginAs($this->owner);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'Based on old feedback'])->assertConflict();
        $this->getJson($this->staffFeedback($s))->assertOk()->assertJsonPath('data.status', 'pending');
    }
    public function test_reviewed_feedback_and_reply_are_final(): void
    {
        $s = $this->submitted(); $this->loginAs($this->owner); $url = $this->staffFeedback($s).'/review';
        $this->putJson($url, ['revision' => 1, 'reply' => 'Final reply'])->assertOk();
        $this->putJson($url, ['revision' => 2, 'reply' => 'Another reply'])->assertConflict();
        $this->loginAs($this->member); $this->putJson($this->feedback($s), $this->feedbackInput(2))->assertConflict();
        $this->getJson($this->feedback($s))->assertOk()->assertJsonPath('data.reply', 'Final reply');
    }
    public function test_review_requires_feedback_and_nonempty_reply(): void
    {
        $s = $this->closedSession(); $this->loginAs($this->owner);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'Reply'])->assertNotFound();
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => ' '])->assertUnprocessable();
    }
    public function test_owner_queue_filters_status_and_omits_free_text(): void
    {
        $s = $this->submitted(); $this->loginAs($this->owner);
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.comment')->assertJsonMissingPath('data.0.reply')->assertJsonPath('meta.per_page', 20);
        $this->putJson($this->staffFeedback($s).'/review', ['revision' => 1, 'reply' => 'Reviewed'])->assertOk();
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->queueUrl('?status=reviewed'))->assertOk()->assertJsonCount(1, 'data');
    }
    public function test_trainer_queue_contains_only_current_assigned_members(): void
    {
        $s = $this->submitted(); $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(0, 'data');
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(1, 'data'); $link->delete();
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(0, 'data');
    }
    public function test_help_filter_and_invalid_queue_filters(): void
    {
        $this->submitted(); $this->loginAs($this->owner);
        $this->getJson($this->queueUrl('?needs_help=1'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->queueUrl('?needs_help=0'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->queueUrl('?status=unknown'))->assertUnprocessable(); $this->getJson($this->queueUrl('?page=0'))->assertUnprocessable();
    }
    public function test_cross_gym_member_and_wrong_member_session_are_not_found(): void
    {
        $s = $this->submitted(); $other = $this->person('member'); $foreign = $this->person('member', Gym::factory()->create()); $this->loginAs($this->owner);
        $this->getJson($this->staffFeedback($s, $other))->assertNotFound(); $this->getJson($this->staffFeedback($s, $foreign))->assertNotFound();
    }
    public function test_inactive_member_feedback_is_hidden_from_staff_queue_and_detail(): void
    {
        $s = $this->submitted(); $this->member->update(['status' => 'inactive']); $this->loginAs($this->owner);
        $this->getJson($this->queueUrl())->assertOk()->assertJsonCount(0, 'data'); $this->getJson($this->staffFeedback($s))->assertUnprocessable();
    }
    public function test_feedback_does_not_change_closed_session_revision_or_results(): void
    {
        $s = $this->closedSession(); $this->putJson($this->feedback($s), $this->feedbackInput())->assertOk();
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.revision', $s['revision'])->assertJsonPath('data.status', 'completed')->assertJsonPath('data.sets.0.reps', 10);
    }
    public function test_suspended_gym_blocks_feedback(): void
    {
        $s = $this->submitted(); $this->gym->forceFill(['status' => 'suspended'])->save(); $this->getJson($this->feedback($s))->assertForbidden();
    }
    public function test_guest_cannot_read_feedback(): void
    {
        $s = $this->submitted(); $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', ''); $this->getJson($this->feedback($s))->assertUnauthorized();
    }
}
