<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymExerciseAlternative;
use App\Models\GymEquipment;
use App\Models\SessionSubstitution;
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

class SessionAlternativeTest extends TestCase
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

    private function altUrl(array $session, string $suffix = 'alternatives', int $position = 1): string
    {
        return $this->sessions($session['id'].'/exercises/'.$position.'/'.$suffix);
    }
    private function source(array $session): int { return $session['workout']['day']['exercises'][0]['exercise_id']; }
    private function approved(array $session, int $priority = 10): GymExercise
    {
        $target = $this->exercise();
        GymExerciseAlternative::create(['gym_id' => $this->gym->id, 'exercise_id' => $this->source($session), 'alternative_id' => $target->id,
            'priority' => $priority, 'approved_by' => $this->owner->user_id, 'approved_at' => now()]);
        return $target;
    }
    private function change(array $session, GymExercise $target, int $revision = 1): array
    {
        return ['revision' => $revision, 'alternative_id' => $target->id, 'reason' => 'equipment_busy', 'notes' => 'Machine occupied'];
    }
    private function equipment(GymExercise $target, string $status = 'available'): GymEquipment
    {
        $item = GymEquipment::create(['gym_id' => $this->gym->id, 'name' => 'Machine', 'code' => strtoupper(bin2hex(random_bytes(4))), 'status' => $status]);
        $target->equipment()->attach($item->id); return $item;
    }
    public function test_lists_only_direct_approved_alternatives_in_priority_order(): void
    {
        $s = $this->started(); $later = $this->approved($s, 20); $first = $this->approved($s, 1); $this->exercise();
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.alternative_id', $first->id)->assertJsonPath('meta.session_revision', 1)->assertJsonMissingPath('data.0.media_ids');
    }
    public function test_replacement_changes_session_only_and_records_original(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk()->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.workout.day.exercises.0.exercise_id', $target->id)->assertJsonPath('data.substitutions.0.source_exercise_id', $this->source($s));
        $version = MemberPlanVersion::findOrFail($s['version_id']); $this->assertSame($this->source($s), $version->snapshot['days'][0]['exercises'][0]['exercise_id']);
        $this->assertDatabaseCount('session_substitutions', 1);
    }
    public function test_preserves_targets_and_clears_prescribed_load_on_substitution(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk()
            ->assertJsonPath('data.workout.day.exercises.0.sets.0.reps_min', 8)->assertJsonPath('data.workout.day.exercises.0.sets.0.rest_seconds', 60)
            ->assertJsonPath('data.workout.day.exercises.0.sets.0.weight', null)->assertJsonPath('data.substitutions.0.original_entry.sets.0.weight', '5.00')
            ->assertJsonPath('data.sets.0.status', 'pending');
    }
    public function test_unapproved_self_and_missing_targets_are_rejected(): void
    {
        $s = $this->started(); $target = $this->exercise();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertUnprocessable();
        $input = $this->change($s, $target); $input['alternative_id'] = $this->source($s); $this->putJson($this->altUrl($s, 'alternative'), $input)->assertUnprocessable();
        $input['alternative_id'] = 999999; $this->putJson($this->altUrl($s, 'alternative'), $input)->assertUnprocessable();
        $this->assertDatabaseCount('session_substitutions', 0);
    }
    public function test_reverse_approval_does_not_authorize_replacement(): void
    {
        $s = $this->started(); $target = $this->exercise();
        GymExerciseAlternative::create(['gym_id' => $this->gym->id, 'exercise_id' => $target->id, 'alternative_id' => $this->source($s), 'priority' => 1, 'approved_by' => $this->owner->user_id, 'approved_at' => now()]);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertUnprocessable();
    }
    public function test_foreign_gym_target_is_never_delivered(): void
    {
        $s = $this->started(); $target = $this->approved($s); $target->update(['gym_id' => Gym::factory()->create()->id]);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertUnprocessable();
    }
    public function test_archived_and_different_type_alternatives_are_hidden(): void
    {
        $s = $this->started(); $archived = $this->approved($s); $archived->update(['status' => 'archived']);
        $other = $this->approved($s); $other->update(['exercise_type' => 'cardio']);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $archived))->assertUnprocessable();
    }
    public function test_restricted_alternative_is_hidden_and_rejected(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $target->id, 'reason' => 'Private reason', 'created_by' => $this->owner->user_id]);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(0, 'data')->assertDontSee('Private reason');
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertUnprocessable();
    }
    public function test_unavailable_maintenance_and_archived_equipment_exclude_options(): void
    {
        $s = $this->started();
        foreach (['unavailable', 'maintenance', 'archived'] as $status) { $target = $this->approved($s); $this->equipment($target, $status); }
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(0, 'data');
    }
    public function test_bodyweight_alternative_with_no_equipment_is_available(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(1, 'data')->assertJsonCount(0, 'data.0.equipment');
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
    }
    public function test_availability_is_rechecked_after_options_were_loaded(): void
    {
        $s = $this->started(); $target = $this->approved($s); $item = $this->equipment($target);
        $this->getJson($this->altUrl($s))->assertOk()->assertJsonCount(1, 'data'); $item->update(['status' => 'unavailable']);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertUnprocessable();
    }
    public function test_stale_revision_does_not_replace_exercise(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target, 2))->assertConflict(); $this->assertDatabaseCount('session_substitutions', 0);
    }
    public function test_recorded_or_skipped_exercise_cannot_be_replaced(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->recordUrl($s), $this->performance())->assertOk();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target, 2))->assertConflict();
        $this->putJson($this->recordUrl($s), ['revision' => 2, 'status' => 'skipped', 'notes' => 'Stop'])->assertOk();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target, 3))->assertConflict();
    }
    public function test_only_one_replacement_per_position_and_retry_does_not_duplicate(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertConflict();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target, 2))->assertConflict(); $this->assertDatabaseCount('session_substitutions', 1);
    }
    public function test_replacement_allows_actual_logging_and_completion(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
        $this->putJson($this->recordUrl($s), $this->performance(2))->assertOk();
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 3])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.substitutions.0.alternative_exercise_id', $target->id);
    }
    public function test_closed_session_cannot_be_replaced(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 1])->assertOk();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target, 2))->assertConflict(); $this->getJson($this->altUrl($s))->assertConflict();
    }
    public function test_new_restriction_on_selected_alternative_blocks_writes_but_not_abandon(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $target->id, 'reason' => 'Review', 'created_by' => $this->owner->user_id]);
        $this->putJson($this->recordUrl($s), $this->performance(2))->assertUnprocessable();
        $this->postJson($this->sessions($s['id'].'/complete'), ['revision' => 2])->assertUnprocessable();
        $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 2])->assertOk();
    }
    public function test_revoked_approval_blocks_selected_alternative_logging(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
        GymExerciseAlternative::where('alternative_id', $target->id)->delete(); $this->putJson($this->recordUrl($s), $this->performance(2))->assertUnprocessable();
    }
    public function test_snapshot_text_survives_later_catalogue_changes(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk();
        $target->update(['instructions' => 'Changed later']);
        $this->getJson($this->sessions($s['id']))->assertOk()->assertJsonPath('data.workout.day.exercises.0.exercise.instructions', 'Original approved instructions');
    }
    public function test_other_member_and_staff_cannot_change_session(): void
    {
        $s = $this->started(); $target = $this->approved($s); $this->loginAs($this->person('member'));
        $this->getJson($this->altUrl($s))->assertNotFound(); $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertNotFound();
        $this->loginAs($this->owner); $this->getJson($this->altUrl($s))->assertForbidden();
    }
    public function test_validation_and_identity_injection_cannot_override_session_data(): void
    {
        $s = $this->started(); $target = $this->approved($s); $input = $this->change($s, $target); $input['reason'] = 'unknown';
        $this->putJson($this->altUrl($s, 'alternative'), $input)->assertUnprocessable();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target) + ['member_id' => $this->owner->id, 'sets' => [], 'approved_by' => 999])->assertOk()->assertJsonCount(1, 'data.sets');
        $this->assertDatabaseHas('workout_sessions', ['id' => $s['id'], 'member_id' => $this->member->id]);
    }
    public function test_missing_position_returns_not_found(): void
    {
        $s = $this->started(); $target = $this->approved($s);
        $this->getJson($this->altUrl($s, 'alternatives', 2))->assertNotFound();
        $this->putJson($this->altUrl($s, 'alternative', 0), $this->change($s, $target))->assertNotFound();
    }
    public function test_busy_reason_does_not_globally_change_equipment_status(): void
    {
        $s = $this->started(); $target = $this->approved($s); $item = $this->equipment($target);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk(); $this->assertSame('available', $item->fresh()->status);
    }
    public function test_member_can_read_only_snapshot_referenced_session_media(): void
    {
        $s = $this->started(); $target = $this->approved($s); $path = 'session-alternative/test.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a1ZkAAAAASUVORK5CYII='));
        $media = GymMedia::create(['gym_id' => $this->gym->id, 'target_type' => 'exercise', 'target_id' => $target->id, 'kind' => 'image', 'path' => $path,
            'mime_type' => 'image/png', 'size_bytes' => Storage::disk('local')->size($path), 'is_primary' => true, 'uploaded_by' => $this->owner->user_id]);
        $url = $this->sessions($s['id'].'/media/'.$media->id.'/content');
        $this->get($url)->assertNotFound();
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk(); $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson($this->sessions($s['id'].'/abandon'), ['revision' => 2])->assertOk(); $this->get($url)->assertForbidden();
    }
    public function test_guest_is_unauthorized(): void
    {
        $s = $this->started(); $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', ''); $this->getJson($this->altUrl($s))->assertUnauthorized();
    }
    public function test_archived_frozen_alternative_equipment_blocks_logging_after_link_removal(): void
    {
        $s = $this->started(); $target = $this->approved($s); $item = $this->equipment($target);
        $this->putJson($this->altUrl($s, 'alternative'), $this->change($s, $target))->assertOk(); $target->equipment()->detach(); $item->update(['status' => 'archived']);
        $this->putJson($this->recordUrl($s), $this->performance(2))->assertUnprocessable();
    }
}
