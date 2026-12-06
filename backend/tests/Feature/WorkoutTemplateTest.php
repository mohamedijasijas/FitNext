<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymMembership;
use App\Models\WorkoutTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkoutTemplateTest extends TestCase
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
        $this->withToken($person->user->createToken('template-test')->plainTextToken);
    }

    private function url(string $suffix = ''): string { return '/api/v1/gyms/'.$this->gym->id.'/workout-templates'.($suffix === '' ? '' : '/'.$suffix); }

    private function exercise(?Gym $gym = null, string $status = 'active'): GymExercise
    {
        $name = 'Exercise '.bin2hex(random_bytes(4));

        return GymExercise::create(['gym_id' => ($gym ?? $this->gym)->id, 'name' => $name, 'name_key' => mb_strtolower($name),
            'primary_muscle' => 'chest', 'secondary_muscles' => [], 'exercise_type' => 'strength', 'difficulty' => 'beginner',
            'instructions' => 'Original instructions', 'coaching_cues' => ['Controlled movement'], 'status' => $status]);
    }

    private function set(array $overrides = []): array
    {
        return array_replace(['target_type' => 'reps', 'reps_min' => 8, 'reps_max' => 12, 'weight' => 5,
            'weight_unit' => 'kg', 'weight_mode' => 'per_hand', 'rest_seconds' => 60], $overrides);
    }

    private function day(array $exercises): array
    {
        return ['name' => 'Chest Day', 'is_rest_day' => false, 'exercises' => array_map(fn ($exercise) => ['exercise_id' => $exercise->id, 'sets' => [$this->set()]], $exercises)];
    }

    private function create(array $data = []): array
    {
        return $this->postJson($this->url(), $data + ['name' => 'Chest Routine'])->assertCreated()->json('data');
    }

    private function write(array $template, array $days)
    {
        return $this->putJson($this->url($template['id'].'/structure'), ['revision' => $template['revision'], 'days' => $days]);
    }

    private function ready(?GymExercise $exercise = null): array
    {
        return $this->write($this->create(), [$this->day([$exercise ?? $this->exercise()])])->assertOk()->json('data');
    }

    private function publish(array $template)
    {
        return $this->postJson($this->url($template['id'].'/publish'), ['revision' => $template['revision']]);
    }

    public function test_guest_and_member_cannot_use_template_builder(): void
    {
        $this->app['auth']->forgetGuards(); $this->withHeader('Authorization', '');
        $this->getJson($this->url())->assertUnauthorized();
        $this->loginAs($this->person('member'));
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), ['name' => 'No'])->assertForbidden();
    }

    public function test_create_starts_with_empty_draft_revision_one(): void
    {
        $template = $this->create(['name' => '  Chest   Routine  ', 'goal' => 'General strength']);
        $this->assertSame('Chest Routine', $template['name']);
        $this->assertSame('draft', $template['status']);
        $this->assertSame(1, $template['revision']);
        $this->assertSame([], $template['days']);
        $this->assertSame($this->owner->user_id, $template['created_by']);
    }

    public function test_creation_rejects_privilege_fields_and_invalid_header(): void
    {
        $this->postJson($this->url(), ['name' => 'Hijack', 'gym_id' => 999, 'status' => 'published'])->assertUnprocessable();
        $this->postJson($this->url(), ['name' => '', 'difficulty' => 'unknown'])->assertUnprocessable();
        $this->assertDatabaseCount('workout_templates', 0);
        $this->postJson($this->url(), ['name' => 'Safe Draft', 'gym_id' => null, 'created_by' => null, 'revision' => null, 'days' => []])
            ->assertCreated()->assertJsonPath('data.gym_id', $this->gym->id)->assertJsonPath('data.revision', 1)->assertJsonPath('data.created_by', $this->owner->user_id);
    }

    public function test_header_patch_requires_current_revision_and_preserves_structure(): void
    {
        $template = $this->ready();
        $this->patchJson($this->url((string) $template['id']), ['revision' => $template['revision'], 'name' => 'Updated Routine', 'goal' => null])
            ->assertOk()->assertJsonPath('data.revision', 3)->assertJsonCount(1, 'data.days');
        $this->patchJson($this->url((string) $template['id']), ['revision' => $template['revision'], 'name' => 'Stale'])->assertStatus(409);
        $this->assertDatabaseHas('workout_templates', ['id' => $template['id'], 'name' => 'Updated Routine']);
    }

    public function test_full_structure_replacement_controls_day_exercise_and_set_order(): void
    {
        $one = $this->exercise(); $two = $this->exercise();
        $day = $this->day([$two, $one]);
        $day['exercises'][0]['sets'][] = $this->set(['weight' => 7.5]);
        $template = $this->write($this->create(), [$day, ['name' => 'Rest', 'is_rest_day' => true, 'exercises' => []]])->assertOk()
            ->assertJsonPath('data.days.0.position', 1)->assertJsonPath('data.days.0.exercises.0.exercise_id', $two->id)
            ->assertJsonPath('data.days.0.exercises.0.sets.1.position', 2)->assertJsonPath('data.days.0.exercises.0.sets.1.weight', '7.50')->json('data');
        $this->assertSame(2, $template['day_count']);
    }

    public function test_empty_structure_clears_draft_and_cascades_child_rows(): void
    {
        $template = $this->ready();
        $this->write($template, [])->assertOk()->assertJsonCount(0, 'data.days');
        $this->assertDatabaseCount('workout_template_days', 0);
        $this->assertDatabaseCount('workout_template_entries', 0);
        $this->assertDatabaseCount('workout_template_sets', 0);
    }

    public function test_stale_structure_update_does_not_delete_existing_tree(): void
    {
        $template = $this->ready();
        $dayId = $template['days'][0]['id'];
        $template['revision'] = 1;
        $this->write($template, [])->assertStatus(409);
        $this->assertDatabaseHas('workout_template_days', ['id' => $dayId]);
    }

    public function test_foreign_missing_and_archived_exercise_references_are_rejected(): void
    {
        $template = $this->create();
        $foreign = $this->exercise(Gym::factory()->create());
        $archived = $this->exercise(null, 'archived');
        foreach ([$foreign, $archived] as $exercise) { $this->write($template, [$this->day([$exercise])])->assertUnprocessable(); }
        $day = $this->day([$this->exercise()]); $day['exercises'][0]['exercise_id'] = 999999;
        $this->write($template, [$day])->assertUnprocessable();
        $this->assertDatabaseCount('workout_template_days', 0);
    }

    public function test_invalid_structure_keeps_previous_header_revision_and_tree(): void
    {
        $template = $this->ready();
        $day = $this->day([$this->exercise()]); $day['exercises'][0]['sets'][0]['reps_min'] = 20;
        $this->write($template, [$day])->assertUnprocessable();
        $this->getJson($this->url((string) $template['id']))->assertOk()->assertJsonPath('data.revision', $template['revision'])
            ->assertJsonPath('data.days.0.id', $template['days'][0]['id']);
    }

    public function test_rep_and_time_targets_have_exclusive_valid_shapes(): void
    {
        $template = $this->create();
        $day = $this->day([$this->exercise()]);
        foreach ([['reps_min' => null], ['reps_max' => 2], ['duration_seconds' => 30], ['target_type' => 'time']] as $invalid) {
            $day['exercises'][0]['sets'] = [$this->set($invalid)];
            $this->write($template, [$day])->assertUnprocessable();
        }
        $day['exercises'][0]['sets'] = [$this->set(['target_type' => 'time', 'reps_min' => null, 'reps_max' => null, 'duration_seconds' => 45])];
        $this->write($template, [$day])->assertOk()->assertJsonPath('data.days.0.exercises.0.sets.0.duration_seconds', 45);
    }

    public function test_numeric_weight_needs_unit_and_basis_while_bodyweight_has_no_load(): void
    {
        $template = $this->create(); $day = $this->day([$this->exercise()]);
        foreach ([['weight_unit' => null], ['weight_mode' => null], ['weight_mode' => 'bodyweight'], ['weight' => null]] as $invalid) {
            $day['exercises'][0]['sets'] = [$this->set($invalid)];
            $this->write($template, [$day])->assertUnprocessable();
        }
        $day['exercises'][0]['sets'] = [$this->set(['weight' => null, 'weight_unit' => null, 'weight_mode' => 'bodyweight'])];
        $this->write($template, [$day])->assertOk()->assertJsonPath('data.days.0.exercises.0.sets.0.weight', null);
    }

    public function test_set_ranges_and_nested_identity_injection_are_rejected(): void
    {
        $template = $this->create(); $day = $this->day([$this->exercise()]);
        foreach ([['weight' => -1], ['weight' => '1.234'], ['rest_seconds' => 1801], ['reps_min' => 0], ['id' => 999]] as $invalid) {
            $day['exercises'][0]['sets'] = [$this->set($invalid)];
            $this->write($template, [$day])->assertUnprocessable();
        }
        $day['exercises'][0]['sets'] = [$this->set()]; $day['exercises'][0]['position'] = 99;
        $this->write($template, [$day])->assertUnprocessable();
    }

    public function test_rest_days_cannot_contain_exercises(): void
    {
        $day = $this->day([$this->exercise()]); $day['is_rest_day'] = true;
        $this->write($this->create(), [$day])->assertUnprocessable();
    }

    public function test_publish_rejects_empty_template_empty_training_day_and_rest_only_plan(): void
    {
        $template = $this->create(); $this->publish($template)->assertUnprocessable();
        $template = $this->write($template, [['name' => 'Empty Day', 'exercises' => []]])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
        $template = $this->write($template, [['name' => 'Rest', 'is_rest_day' => true, 'exercises' => []]])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
    }

    public function test_publish_creates_snapshot_and_retry_does_not_republish(): void
    {
        $template = $this->ready();
        $published = $this->publish($template)->assertOk()->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.days.0.exercises.0.uses_snapshot', true)->json('data');
        $again = $this->publish($template)->assertOk()->json('data');
        $this->assertSame($published['revision'], $again['revision']);
        $this->assertSame($published['published_at'], $again['published_at']);
    }

    public function test_published_text_and_equipment_snapshot_survive_catalogue_edits(): void
    {
        $exercise = $this->exercise();
        $item = GymEquipment::create(['gym_id' => $this->gym->id, 'name' => 'Original Bench', 'code' => 'BENCH-01', 'status' => 'available']);
        $exercise->equipment()->attach($item->id);
        $template = $this->publish($this->ready($exercise))->assertOk()->json('data');
        $exercise->update(['instructions' => 'Changed instructions', 'status' => 'archived']);
        $item->update(['name' => 'Renamed Bench']);
        $this->getJson($this->url((string) $template['id']))->assertOk()
            ->assertJsonPath('data.days.0.exercises.0.exercise.instructions', 'Original instructions')
            ->assertJsonPath('data.days.0.exercises.0.exercise.equipment.0.name', 'Original Bench')
            ->assertJsonPath('data.days.0.exercises.0.source_status', 'archived');
    }

    public function test_published_header_and_structure_cannot_be_edited(): void
    {
        $template = $this->publish($this->ready())->assertOk()->json('data');
        $this->patchJson($this->url((string) $template['id']), ['revision' => $template['revision'], 'name' => 'No'])->assertStatus(409);
        $this->write($template, [])->assertStatus(409);
    }

    public function test_publish_rechecks_active_exercises_and_archived_equipment(): void
    {
        $exercise = $this->exercise(); $template = $this->ready($exercise);
        $exercise->update(['status' => 'archived']); $this->publish($template)->assertUnprocessable();
        $exercise->update(['status' => 'active']);
        $item = GymEquipment::create(['gym_id' => $this->gym->id, 'name' => 'Old', 'code' => 'OLD-01', 'status' => 'archived']);
        $exercise->equipment()->attach($item->id);
        $this->publish($template)->assertUnprocessable();
        $this->assertDatabaseHas('workout_templates', ['id' => $template['id'], 'status' => 'draft', 'revision' => $template['revision']]);
    }

    public function test_maintenance_equipment_does_not_prevent_publication(): void
    {
        $exercise = $this->exercise();
        $item = GymEquipment::create(['gym_id' => $this->gym->id, 'name' => 'Bench', 'code' => 'B-01', 'status' => 'maintenance']);
        $exercise->equipment()->attach($item->id);
        $this->publish($this->ready($exercise))->assertOk()->assertJsonPath('data.days.0.exercises.0.exercise.equipment_available', false);
    }

    public function test_superset_uses_equal_rounds_and_rest_after_final_entry(): void
    {
        $day = $this->day([$this->exercise(), $this->exercise()]);
        foreach ($day['exercises'] as $i => &$entry) { $entry['superset_key'] = 'A'; $entry['sets'] = [$this->set(['rest_seconds' => $i === 0 ? 0 : 60])]; }
        unset($entry);
        $template = $this->write($this->create(), [$day])->assertOk()->json('data');
        $this->publish($template)->assertOk();
    }

    public function test_superset_singleton_and_noncontiguous_group_fail_publication(): void
    {
        $day = $this->day([$this->exercise(), $this->exercise(), $this->exercise()]);
        $day['exercises'][0]['superset_key'] = 'A';
        $day['exercises'][0]['sets'][0]['rest_seconds'] = 0;
        $template = $this->write($this->create(), [$day])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
        $day['exercises'][2]['superset_key'] = 'A';
        $template = $this->write($template, [$day])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
    }

    public function test_superset_unequal_counts_or_intermediate_rest_fail_publication(): void
    {
        $day = $this->day([$this->exercise(), $this->exercise()]);
        $day['exercises'][0]['superset_key'] = 'A'; $day['exercises'][1]['superset_key'] = 'A';
        $template = $this->write($this->create(), [$day])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
        $day['exercises'][0]['sets'][0]['rest_seconds'] = 0;
        $day['exercises'][1]['sets'][] = $this->set();
        $template = $this->write($template, [$day])->assertOk()->json('data');
        $this->publish($template)->assertUnprocessable();
    }

    public function test_duplicate_creates_independent_draft_ids_and_clears_snapshots(): void
    {
        $source = $this->publish($this->ready())->assertOk()->json('data');
        $copy = $this->postJson($this->url($source['id'].'/duplicate'), ['name' => 'My Copy'])->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 1)->assertJsonPath('data.days.0.exercises.0.uses_snapshot', false)->json('data');
        $this->assertNotSame($source['id'], $copy['id']);
        $this->assertNotSame($source['days'][0]['id'], $copy['days'][0]['id']);
        $this->write($copy, [])->assertOk();
        $this->getJson($this->url((string) $source['id']))->assertOk()->assertJsonCount(1, 'data.days');
    }

    public function test_trainer_sees_own_drafts_and_shared_published_but_not_other_drafts(): void
    {
        $hidden = $this->create(); $shared = $this->publish($this->ready())->assertOk()->json('data');
        $this->loginAs($this->person('trainer')); $own = $this->create();
        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson($this->url((string) $hidden['id']))->assertNotFound();
        $this->getJson($this->url((string) $shared['id']))->assertOk();
        $this->patchJson($this->url((string) $shared['id']), ['revision' => $shared['revision'], 'name' => 'No'])->assertForbidden();
        $this->patchJson($this->url((string) $own['id']), ['revision' => 1, 'name' => 'Own Draft'])->assertOk();
    }

    public function test_trainer_can_duplicate_shared_template_as_own_draft(): void
    {
        $source = $this->publish($this->ready())->assertOk()->json('data');
        $trainer = $this->person('trainer'); $this->loginAs($trainer);
        $this->postJson($this->url($source['id'].'/duplicate'), [])->assertCreated()->assertJsonPath('data.created_by', $trainer->user_id)->assertJsonPath('data.status', 'draft');
    }

    public function test_admin_can_manage_another_users_draft(): void
    {
        $template = $this->ready();
        $this->loginAs($this->person('admin'));
        $this->patchJson($this->url((string) $template['id']), ['revision' => $template['revision'], 'goal' => 'Updated goal'])->assertOk();
    }

    public function test_archive_preserves_content_and_requires_copy_for_reuse(): void
    {
        $template = $this->publish($this->ready())->assertOk()->json('data');
        $archived = $this->postJson($this->url($template['id'].'/archive'), ['revision' => $template['revision']])->assertOk()->assertJsonCount(1, 'data.days')->json('data');
        $this->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url().'?status=archived')->assertOk()->assertJsonCount(1, 'data');
        $this->publish($archived)->assertStatus(409);
        $this->postJson($this->url($template['id'].'/duplicate'), [])->assertCreated()->assertJsonPath('data.status', 'draft');
    }

    public function test_cross_gym_template_reads_writes_and_duplication_are_blocked(): void
    {
        $template = $this->ready();
        $other = Gym::factory()->create(); $this->loginAs($this->person('owner', $other));
        $base = '/api/v1/gyms/'.$other->id.'/workout-templates/'.$template['id'];
        $this->getJson($base)->assertNotFound();
        $this->patchJson($base, ['revision' => 2, 'name' => 'No'])->assertNotFound();
        $this->postJson($base.'/duplicate', [])->assertNotFound();
        $this->postJson($base.'/publish', ['revision' => 2])->assertNotFound();
    }

    public function test_filters_pagination_and_list_summaries(): void
    {
        $this->create(['name' => 'Find This', 'difficulty' => 'advanced']); $this->create(['name' => 'Other']);
        $this->getJson($this->url().'?search=Find&difficulty=advanced&status=draft&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)->assertJsonMissingPath('data.0.days');
        $this->getJson($this->url().'?per_page=1000&status=unknown')->assertUnprocessable();
    }

    public function test_inactive_membership_and_suspended_gym_block_template_access(): void
    {
        $trainer = $this->person('trainer', null, ['status' => 'inactive']); $this->loginAs($trainer);
        $this->getJson($this->url())->assertNotFound();
        $this->loginAs($this->owner); $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->postJson($this->url(), ['name' => 'No'])->assertForbidden();
    }
}
