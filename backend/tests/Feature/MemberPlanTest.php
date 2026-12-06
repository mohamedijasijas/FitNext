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

class MemberPlanTest extends TestCase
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

    public function test_assignment_copies_published_template_into_member_draft_without_activation(): void
    {
        $version = $this->draft();
        $this->assertSame('draft', $version['status']); $this->assertSame(1, $version['version_no']);
        $this->assertSame('5.00', $version['document']['days'][0]['exercises'][0]['sets'][0]['weight']);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.active_version_id', null)->assertJsonPath('data.draft_version_id', $version['id']);
    }

    public function test_only_published_same_gym_template_can_be_assigned(): void
    {
        $draft = WorkoutTemplate::create(['gym_id' => $this->gym->id, 'name' => 'Draft', 'status' => 'draft']);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $draft->id])->assertStatus(409);
        $published = $this->template(); $published->update(['status' => 'archived']);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $published->id])->assertStatus(409);
        $other = WorkoutTemplate::create(['gym_id' => Gym::factory()->create()->id, 'name' => 'Foreign', 'status' => 'published']);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $other->id])->assertNotFound();
        $this->assertDatabaseCount('member_plans', 0);
    }

    public function test_one_pending_draft_and_revision_prevent_duplicate_creation(): void
    {
        $template = $this->template(); $draft = $this->draft($template);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $template->id])->assertStatus(409);
        $this->postJson($this->url('versions'), ['revision' => $draft['revision'], 'template_id' => $template->id])->assertStatus(409);
        $this->assertDatabaseCount('member_plan_versions', 1);
    }

    public function test_customization_changes_member_targets_but_not_template(): void
    {
        $template = $this->template(); $version = $this->draft($template); $document = $this->document($version);
        $document['days'][0]['exercises'][0]['sets'][0]['weight'] = '9.00';
        $this->putJson($this->url('versions/'.$version['id']), $document)->assertOk()->assertJsonPath('data.document.days.0.exercises.0.sets.0.weight', '9.00')->assertJsonPath('meta.plan_revision', 2);
        $this->assertSame('5.00', $template->days[0]->entries[0]->sets[0]->weight);
    }

    public function test_stale_and_invalid_draft_updates_preserve_previous_content(): void
    {
        $version = $this->draft(); $document = $this->document($version); $document['revision'] = 99;
        $this->putJson($this->url('versions/'.$version['id']), $document)->assertStatus(409);
        $document['revision'] = $version['revision']; $document['days'][0]['exercises'][0]['sets'][0]['reps_max'] = 2;
        $this->putJson($this->url('versions/'.$version['id']), $document)->assertUnprocessable();
        $this->getJson($this->url('versions/'.$version['id']))->assertOk()->assertJsonPath('meta.plan_revision', 1)->assertJsonPath('data.document.days.0.exercises.0.sets.0.reps_max', 12);
    }

    public function test_member_restriction_blocks_publication_until_draft_is_customized(): void
    {
        $blocked = $this->exercise(); $version = $this->draft($this->template($blocked));
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $blocked->id, 'reason' => 'Review required']);
        $this->publish($version)->assertUnprocessable();
        $document = $this->document($version); $document['days'][0]['exercises'][0]['exercise_id'] = $this->exercise()->id;
        $version = $this->data($this->putJson($this->url('versions/'.$version['id']), $document)->assertOk());
        $this->publish($version)->assertOk();
    }

    public function test_publication_preserves_template_text_and_is_idempotent(): void
    {
        $exercise = $this->exercise(); $template = $this->template($exercise);
        $exercise->update(['instructions' => 'New catalogue instructions']);
        $draft = $this->draft($template); $published = $this->data($this->publish($draft)->assertOk());
        $this->assertSame('Original approved instructions', $published['snapshot']['days'][0]['exercises'][0]['exercise']['instructions']);
        $this->publish($draft)->assertOk()->assertJsonPath('meta.plan_revision', $published['revision']);
        $this->assertDatabaseCount('member_plan_activations', 0);
    }

    public function test_draft_cannot_be_activated_and_published_version_is_immutable(): void
    {
        $draft = $this->draft();
        $this->postJson($this->url('versions/'.$draft['id'].'/activate'), ['revision' => $draft['revision']])->assertStatus(409);
        $published = $this->data($this->publish($draft)->assertOk());
        $this->putJson($this->url('versions/'.$published['id']), $this->document($published))->assertStatus(409);
        $this->deleteJson($this->url('versions/'.$published['id']), ['revision' => $published['revision']])->assertStatus(409);
    }

    public function test_activation_rechecks_new_restrictions_after_publication(): void
    {
        $exercise = $this->exercise(); $published = $this->data($this->publish($this->draft($this->template($exercise)))->assertOk());
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $exercise->id, 'reason' => 'New restriction']);
        $this->postJson($this->url('versions/'.$published['id'].'/activate'), ['revision' => $published['revision']])->assertUnprocessable();
        $this->assertDatabaseCount('member_plan_activations', 0);
    }

    public function test_active_pointer_is_unique_and_publication_does_not_switch_it(): void
    {
        $first = $this->active();
        $second = $this->data($this->postJson($this->url('versions/'.$first['id'].'/revise'), ['revision' => $first['revision']])->assertCreated());
        $second = $this->data($this->publish($second)->assertOk());
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.active_version_id', $first['id']);
        $response = $this->postJson($this->url('versions/'.$second['id'].'/activate'), ['revision' => $second['revision']])->assertOk()->assertJsonPath('data.active_version_id', $second['id']);
        $this->postJson($this->url('versions/'.$second['id'].'/activate'), ['revision' => $second['revision']])->assertOk()->assertJsonPath('data.revision', $response->json('data.revision'));
        $this->assertDatabaseCount('member_plans', 1); $this->assertDatabaseCount('member_plan_activations', 1);
    }

    public function test_revision_draft_has_lineage_and_old_snapshot_remains_unchanged(): void
    {
        $old = $this->active();
        $draft = $this->data($this->postJson($this->url('versions/'.$old['id'].'/revise'), ['revision' => $old['revision']])->assertCreated()->assertJsonPath('data.source_version_id', $old['id']));
        $document = $this->document($draft); $document['days'][0]['exercises'][0]['sets'][0]['reps_max'] = 15;
        $draft = $this->data($this->putJson($this->url('versions/'.$draft['id']), $document)->assertOk());
        $this->publish($draft)->assertOk();
        $this->getJson($this->url('versions/'.$old['id']))->assertOk()->assertJsonPath('data.snapshot.days.0.exercises.0.sets.0.reps_max', 12);
    }

    public function test_discard_removes_only_draft_and_does_not_reuse_version_number(): void
    {
        $template = $this->template(); $draft = $this->draft($template);
        $response = $this->deleteJson($this->url('versions/'.$draft['id']), ['revision' => $draft['revision']])->assertOk();
        $this->postJson($this->url('versions'), ['revision' => $response->json('data.revision'), 'template_id' => $template->id])->assertCreated()->assertJsonPath('data.version_no', 2);
    }

    public function test_only_assigned_trainer_or_manager_can_manage_member_plan(): void
    {
        $template = $this->template(); $trainer = $this->person('trainer'); $other = $this->person('trainer');
        TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id]);
        $this->loginAs($other);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $template->id])->assertNotFound();
        $this->loginAs($trainer); $this->draft($template);
        $this->getJson($this->url())->assertOk();
        $this->loginAs($other); $this->getJson($this->url())->assertNotFound();
    }

    public function test_reassignment_revokes_former_trainers_plan_access(): void
    {
        $draft = $this->draft(); $old = $this->person('trainer'); $next = $this->person('trainer');
        $link = TrainerAssignment::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'trainer_id' => $old->id]);
        $this->loginAs($old); $this->getJson($this->url())->assertOk();
        $link->update(['trainer_id' => $next->id]);
        $this->publish($draft)->assertNotFound();
    }

    public function test_cross_member_and_cross_gym_version_ids_cannot_be_used(): void
    {
        $draft = $this->draft(); $otherMember = $this->person('member');
        $template = $this->template();
        $this->postJson($this->url('versions', $otherMember), ['revision' => 0, 'template_id' => $template->id])->assertCreated();
        $this->getJson($this->url('versions/'.$draft['id'], $otherMember))->assertNotFound();
        $otherGym = Gym::factory()->create(); $foreign = $this->person('member', $otherGym);
        $this->getJson($this->url('', $foreign))->assertNotFound();
    }

    public function test_member_reads_only_active_own_plan_and_cannot_manage_drafts(): void
    {
        $active = $this->active(); $other = $this->person('member');
        $this->loginAs($this->member);
        $this->getJson($this->mine().'?member_id='.$other->id)->assertOk()->assertJsonPath('data.version_id', $active['id'])->assertJsonPath('data.requires_review', false);
        $this->getJson($this->url('versions'))->assertForbidden();
        $this->publish($active)->assertForbidden();
        $this->loginAs($other); $this->getJson($this->mine())->assertOk()->assertJsonPath('data', null);
    }

    public function test_draft_only_member_has_no_active_plan_response(): void
    {
        $this->draft(); $this->loginAs($this->member);
        $this->getJson($this->mine())->assertOk()->assertJsonPath('data', null);
    }

    public function test_new_restriction_flags_active_plan_for_review_without_rewriting_it(): void
    {
        $exercise = $this->exercise(); $active = $this->active($this->template($exercise));
        GymExerciseRestriction::create(['gym_id' => $this->gym->id, 'member_id' => $this->member->id, 'exercise_id' => $exercise->id, 'reason' => 'Staff-only reason']);
        $this->loginAs($this->member);
        $this->getJson($this->mine())->assertOk()->assertJsonPath('data.requires_review', true)->assertJsonPath('data.version_id', $active['id'])->assertJsonMissing(['reason' => 'Staff-only reason']);
    }

    public function test_member_media_requires_reference_in_own_active_snapshot(): void
    {
        $exercise = $this->exercise(); $path = 'fitnext-media/'.$this->gym->id.'/test.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC'));
        $media = GymMedia::create(['gym_id' => $this->gym->id, 'target_type' => 'exercise', 'target_id' => $exercise->id, 'kind' => 'image', 'path' => $path, 'mime_type' => 'image/png', 'size_bytes' => 69, 'is_primary' => true]);
        $this->active($this->template($exercise)); $this->loginAs($this->member);
        $this->getJson($this->mine('/media/'.$media->id.'/content'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/v1/gyms/'.$this->gym->id.'/media/'.$media->id.'/content')->assertForbidden();
        $other = $this->person('member'); $this->loginAs($other);
        $this->getJson($this->mine('/media/'.$media->id.'/content'))->assertNotFound();
    }

    public function test_deactivation_preserves_versions_and_stops_member_plan_delivery(): void
    {
        $active = $this->active();
        $this->postJson($this->url('deactivate'), ['revision' => $active['revision']])->assertOk()->assertJsonPath('data.active_version_id', null);
        $this->assertDatabaseCount('member_plan_versions', 1);
        $this->loginAs($this->member); $this->getJson($this->mine())->assertOk()->assertJsonPath('data', null);
    }

    public function test_history_is_paginated_and_omits_large_documents(): void
    {
        $active = $this->active();
        $this->getJson($this->url('versions'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.plan_revision', $active['revision'])->assertJsonMissingPath('data.0.document');
    }

    public function test_inactive_member_and_suspended_gym_cannot_receive_new_plan(): void
    {
        $template = $this->template(); $this->member->update(['status' => 'inactive']);
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $template->id])->assertUnprocessable();
        $this->member->update(['status' => 'active']); $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->postJson($this->url('versions'), ['revision' => 0, 'template_id' => $template->id])->assertForbidden();
    }
}
