<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymLibraryTest extends TestCase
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
        $this->withToken($person->user->createToken('library-test')->plainTextToken);
    }

    private function url(string $path): string
    {
        return '/api/v1/gyms/'.$this->gym->id.'/'.$path;
    }

    private function equipmentData(string $code = 'BENCH-01'): array
    {
        return ['name' => 'Adjustable Bench', 'code' => $code, 'location' => 'Ground floor', 'description' => 'Adjustable training bench'];
    }

    private function exerciseData(string $name = 'Incline Dumbbell Press'): array
    {
        return ['name' => $name, 'primary_muscle' => 'chest', 'secondary_muscles' => ['triceps', 'shoulders'],
            'exercise_type' => 'strength', 'difficulty' => 'beginner',
            'instructions' => 'Follow the demonstration and your trainer instructions.', 'coaching_cues' => ['Use controlled movement.'], 'equipment_ids' => []];
    }

    private function equipment(?Gym $gym = null, string $status = 'available'): GymEquipment
    {
        return GymEquipment::create($this->equipmentData('EQ-'.strtoupper(bin2hex(random_bytes(4)))) + ['gym_id' => ($gym ?? $this->gym)->id, 'status' => $status, 'created_by' => $this->owner->user_id]);
    }

    private function exercise(string $name = 'Test Exercise', ?Gym $gym = null, string $status = 'active'): GymExercise
    {
        $data = $this->exerciseData($name);
        unset($data['equipment_ids']);

        return GymExercise::create($data + ['gym_id' => ($gym ?? $this->gym)->id, 'name_key' => mb_strtolower($name), 'status' => $status, 'created_by' => $this->owner->user_id, 'updated_by' => $this->owner->user_id]);
    }

    public function test_guest_cannot_access_library(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '');
        $this->getJson($this->url('equipment'))->assertUnauthorized();
        $this->postJson($this->url('exercises'), $this->exerciseData())->assertUnauthorized();
    }

    public function test_member_cannot_access_staff_library_endpoints(): void
    {
        $equipment = $this->equipment();
        $exercise = $this->exercise();
        $this->loginAs($this->person('member'));
        foreach (['equipment', 'exercises', 'exercise-options', 'equipment/'.$equipment->id, 'exercises/'.$exercise->id] as $path) {
            $this->getJson($this->url($path))->assertForbidden();
        }
        $this->postJson($this->url('equipment'), $this->equipmentData())->assertForbidden();
        $this->postJson($this->url('exercises'), $this->exerciseData())->assertForbidden();
    }

    public function test_options_supply_allowed_values_and_permissions(): void
    {
        $this->getJson($this->url('exercise-options'))->assertOk()->assertJsonCount(12, 'data.muscle_groups')->assertJsonPath('data.permissions.manage_equipment', true);
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('exercise-options'))->assertOk()->assertJsonPath('data.permissions.manage_equipment', false)->assertJsonPath('data.permissions.edit_exercises', true);
    }

    public function test_owner_creates_equipment_with_normalized_code(): void
    {
        $this->postJson($this->url('equipment'), $this->equipmentData(' bench-01 '))->assertCreated()
            ->assertJsonPath('data.code', 'BENCH-01')->assertJsonPath('data.status', 'available')->assertJsonPath('data.gym_id', $this->gym->id);
        $this->assertDatabaseHas('gym_equipment', ['code' => 'BENCH-01', 'created_by' => $this->owner->user_id]);
    }

    public function test_admin_manages_equipment(): void
    {
        $this->loginAs($this->person('admin'));
        $id = $this->postJson($this->url('equipment'), $this->equipmentData())->assertCreated()->json('data.id');
        $this->patchJson($this->url('equipment/'.$id), ['location' => 'First floor'])->assertOk()->assertJsonPath('data.location', 'First floor');
        $this->patchJson($this->url('equipment/'.$id.'/status'), ['status' => 'maintenance'])->assertOk();
    }

    public function test_equipment_code_is_unique_per_gym_including_archived(): void
    {
        $id = $this->postJson($this->url('equipment'), $this->equipmentData())->assertCreated()->json('data.id');
        $this->patchJson($this->url('equipment/'.$id.'/status'), ['status' => 'archived'])->assertOk();
        $this->postJson($this->url('equipment'), $this->equipmentData('bench-01'))->assertUnprocessable()->assertJsonValidationErrors('code');
        $other = Gym::factory()->create();
        $this->loginAs($this->person('owner', $other));
        $this->postJson('/api/v1/gyms/'.$other->id.'/equipment', $this->equipmentData())->assertCreated();
    }

    public function test_equipment_validation_rejects_bad_code_and_injected_fields(): void
    {
        $this->postJson($this->url('equipment'), $this->equipmentData('bad code'))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson($this->url('equipment'), $this->equipmentData() + ['gym_id' => 999, 'status' => 'archived'])->assertUnprocessable();
        $this->assertDatabaseCount('gym_equipment', 0);
    }

    public function test_equipment_patch_preserves_code_and_clears_nullable_fields(): void
    {
        $item = $this->equipment();
        $this->patchJson($this->url('equipment/'.$item->id), ['name' => 'New Bench', 'description' => null, 'location' => null])->assertOk()
            ->assertJsonPath('data.code', $item->code)->assertJsonPath('data.description', null);
        $this->assertNull($item->fresh()->location);
    }

    public function test_equipment_code_edit_cannot_collide_with_another_item(): void
    {
        $one = $this->equipment();
        $two = $this->equipment();
        $this->patchJson($this->url('equipment/'.$two->id), ['code' => $one->code])->assertUnprocessable();
        $this->assertNotSame($one->code, $two->fresh()->code);
        $this->patchJson($this->url('equipment/'.$one->id), ['code' => $one->code])->assertOk();
    }

    public function test_equipment_search_status_filter_and_pagination_are_gym_scoped(): void
    {
        $match = $this->equipment(null, 'maintenance');
        $this->equipment();
        $this->equipment(Gym::factory()->create(), 'maintenance');
        $this->getJson($this->url('equipment').'?search='.$match->code.'&status=maintenance&per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id)->assertJsonPath('meta.total', 1);
    }

    public function test_trainer_reads_equipment_but_cannot_change_it(): void
    {
        $item = $this->equipment();
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('equipment/'.$item->id))->assertOk();
        $this->postJson($this->url('equipment'), $this->equipmentData())->assertForbidden();
        $this->patchJson($this->url('equipment/'.$item->id), ['name' => 'No'])->assertForbidden();
        $this->patchJson($this->url('equipment/'.$item->id.'/status'), ['status' => 'maintenance'])->assertForbidden();
    }

    public function test_equipment_archive_and_restore_preserve_exercise_links(): void
    {
        $item = $this->equipment();
        $exercise = $this->exercise();
        $exercise->equipment()->attach($item->id);
        $this->patchJson($this->url('equipment/'.$item->id.'/status'), ['status' => 'archived'])->assertOk();
        $this->getJson($this->url('equipment'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url('equipment').'?status=archived')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->url('exercises/'.$exercise->id))->assertOk()->assertJsonPath('data.equipment_available', false)->assertJsonCount(1, 'data.equipment');
        $this->patchJson($this->url('equipment/'.$item->id.'/status'), ['status' => 'available'])->assertOk();
        $this->getJson($this->url('exercises/'.$exercise->id))->assertOk()->assertJsonPath('data.equipment_available', true);
    }

    public function test_trainer_cannot_browse_archived_equipment(): void
    {
        $item = $this->equipment(null, 'archived');
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('equipment/'.$item->id))->assertNotFound();
        $this->getJson($this->url('equipment').'?status=archived')->assertForbidden();
    }

    public function test_equipment_from_other_gym_cannot_be_read_updated_or_archived(): void
    {
        $item = $this->equipment(Gym::factory()->create());
        $this->getJson($this->url('equipment/'.$item->id))->assertNotFound();
        $this->patchJson($this->url('equipment/'.$item->id), ['name' => 'No'])->assertNotFound();
        $this->patchJson($this->url('equipment/'.$item->id.'/status'), ['status' => 'archived'])->assertNotFound();
    }

    public function test_owner_creates_exercise_with_multiple_equipment_items(): void
    {
        $one = $this->equipment();
        $two = $this->equipment();
        $data = $this->exerciseData();
        $data['equipment_ids'] = [$one->id, $two->id];
        $this->postJson($this->url('exercises'), $data)->assertCreated()->assertJsonCount(2, 'data.equipment')
            ->assertJsonPath('data.equipment_available', true)->assertJsonPath('data.status', 'active');
        $this->assertDatabaseCount('gym_exercise_equipment', 2);
    }

    public function test_trainer_can_create_and_edit_shared_exercises_but_cannot_archive(): void
    {
        $trainer = $this->person('trainer');
        $this->loginAs($trainer);
        $id = $this->postJson($this->url('exercises'), $this->exerciseData())->assertCreated()->assertJsonPath('data.created_by', $trainer->user_id)->json('data.id');
        $this->patchJson($this->url('exercises/'.$id), ['instructions' => 'Updated trainer instructions'])->assertOk()->assertJsonPath('data.updated_by', $trainer->user_id);
        $this->patchJson($this->url('exercises/'.$id.'/status'), ['status' => 'archived'])->assertForbidden();
    }

    public function test_exercise_names_are_normalized_and_unique_inside_one_gym(): void
    {
        $this->postJson($this->url('exercises'), $this->exerciseData(' Incline  Dumbbell Press '))->assertCreated()->assertJsonPath('data.name', 'Incline Dumbbell Press');
        $this->postJson($this->url('exercises'), $this->exerciseData('incline dumbbell press'))->assertUnprocessable()->assertJsonValidationErrors('name');
        $other = Gym::factory()->create();
        $this->loginAs($this->person('owner', $other));
        $this->postJson('/api/v1/gyms/'.$other->id.'/exercises', $this->exerciseData('Incline Dumbbell Press'))->assertCreated();
    }

    public function test_exercise_requires_valid_targets_and_instructions(): void
    {
        $data = $this->exerciseData();
        $data['primary_muscle'] = 'unknown';
        $data['difficulty'] = 'expert';
        $data['instructions'] = '';
        $data['exercise_type'] = 'unknown';
        $this->postJson($this->url('exercises'), $data)->assertUnprocessable()->assertJsonValidationErrors(['primary_muscle', 'difficulty', 'instructions', 'exercise_type']);
    }

    public function test_duplicate_or_primary_secondary_muscles_are_rejected_on_create_and_patch(): void
    {
        $data = $this->exerciseData();
        $data['secondary_muscles'] = ['triceps', 'triceps'];
        $this->postJson($this->url('exercises'), $data)->assertUnprocessable();
        $data['secondary_muscles'] = ['chest'];
        $this->postJson($this->url('exercises'), $data)->assertUnprocessable();
        $exercise = $this->exercise();
        $this->patchJson($this->url('exercises/'.$exercise->id), ['primary_muscle' => 'triceps'])->assertUnprocessable();
    }

    public function test_equipment_links_reject_foreign_missing_archived_and_duplicate_ids_atomically(): void
    {
        $foreign = $this->equipment(Gym::factory()->create());
        $archived = $this->equipment(null, 'archived');
        $good = $this->equipment();
        foreach ([[$foreign->id], [999999], [$archived->id], [$good->id, $good->id]] as $ids) {
            $data = $this->exerciseData();
            $data['equipment_ids'] = $ids;
            $this->postJson($this->url('exercises'), $data)->assertUnprocessable();
        }
        $this->assertDatabaseCount('gym_exercises', 0);
        $this->assertDatabaseCount('gym_exercise_equipment', 0);
    }

    public function test_unavailable_equipment_can_be_linked_and_reports_its_status(): void
    {
        $item = $this->equipment(null, 'maintenance');
        $data = $this->exerciseData();
        $data['equipment_ids'] = [$item->id];
        $this->postJson($this->url('exercises'), $data)->assertCreated()->assertJsonPath('data.equipment_available', false)->assertJsonPath('data.equipment.0.status', 'maintenance');
    }

    public function test_patch_can_replace_clear_or_preserve_equipment_links(): void
    {
        $exercise = $this->exercise();
        $one = $this->equipment();
        $two = $this->equipment();
        $exercise->equipment()->attach($one->id);
        $this->patchJson($this->url('exercises/'.$exercise->id), ['difficulty' => 'advanced'])->assertOk()->assertJsonPath('data.equipment.0.id', $one->id);
        $this->patchJson($this->url('exercises/'.$exercise->id), ['equipment_ids' => [$two->id]])->assertOk()->assertJsonPath('data.equipment.0.id', $two->id);
        $this->patchJson($this->url('exercises/'.$exercise->id), ['equipment_ids' => []])->assertOk()->assertJsonCount(0, 'data.equipment')->assertJsonPath('data.equipment_available', true);
    }

    public function test_invalid_patch_rolls_back_name_and_links(): void
    {
        $exercise = $this->exercise();
        $item = $this->equipment();
        $exercise->equipment()->attach($item->id);
        $this->patchJson($this->url('exercises/'.$exercise->id), ['name' => 'Should Not Persist', 'equipment_ids' => [999999]])->assertUnprocessable();
        $this->assertSame('Test Exercise', $exercise->fresh()->name);
        $this->assertSame([$item->id], $exercise->equipment()->pluck('gym_equipment.id')->all());
    }

    public function test_media_links_accept_https_and_reject_unsafe_schemes(): void
    {
        $data = $this->exerciseData();
        $data['demo_url'] = 'javascript:alert(1)';
        $data['image_url'] = 'http://example.com/image.jpg';
        $this->postJson($this->url('exercises'), $data)->assertUnprocessable()->assertJsonValidationErrors(['demo_url', 'image_url']);
        $data['demo_url'] = 'https://example.com/demo.mp4';
        $data['image_url'] = 'https://example.com/image.jpg';
        $id = $this->postJson($this->url('exercises'), $data)->assertCreated()->json('data.id');
        $this->patchJson($this->url('exercises/'.$id), ['demo_url' => null, 'image_url' => null])->assertOk()->assertJsonPath('data.demo_url', null);
    }

    public function test_exercise_update_cannot_change_tenant_identity_attribution_or_status(): void
    {
        $exercise = $this->exercise();
        $this->patchJson($this->url('exercises/'.$exercise->id), ['gym_id' => 999, 'created_by' => 999, 'status' => 'archived'])->assertUnprocessable();
        $this->assertSame($this->gym->id, $exercise->fresh()->gym_id);
        $this->assertSame('active', $exercise->fresh()->status);
    }

    public function test_exercise_search_muscle_type_difficulty_and_equipment_filters(): void
    {
        $match = $this->exercise('Find Me');
        $item = $this->equipment();
        $match->equipment()->attach($item->id);
        $this->exercise('Other');
        $this->exercise('Foreign', Gym::factory()->create());
        $this->getJson($this->url('exercises').'?search=find&muscle=triceps&exercise_type=strength&difficulty=beginner&equipment_id='.$item->id.'&per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id)->assertJsonPath('meta.total', 1);
    }

    public function test_bodyweight_filter_only_returns_exercises_without_equipment(): void
    {
        $bodyweight = $this->exercise('Bodyweight');
        $machine = $this->exercise('Machine');
        $machine->equipment()->attach($this->equipment()->id);
        $this->getJson($this->url('exercises').'?bodyweight_only=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $bodyweight->id);
    }

    public function test_archive_hides_exercise_and_restore_retains_content_and_links(): void
    {
        $exercise = $this->exercise();
        $exercise->equipment()->attach($this->equipment()->id);
        $this->patchJson($this->url('exercises/'.$exercise->id.'/status'), ['status' => 'archived'])->assertOk();
        $this->getJson($this->url('exercises'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url('exercises').'?status=archived')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson($this->url('exercises/'.$exercise->id), ['name' => 'No'])->assertStatus(409);
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('exercises/'.$exercise->id))->assertNotFound();
        $this->getJson($this->url('exercises').'?status=archived')->assertForbidden();
        $this->loginAs($this->owner);
        $this->patchJson($this->url('exercises/'.$exercise->id.'/status'), ['status' => 'active'])->assertOk()->assertJsonCount(1, 'data.equipment');
    }

    public function test_cross_gym_exercise_reads_writes_and_filters_are_blocked(): void
    {
        $other = Gym::factory()->create();
        $exercise = $this->exercise('Other Gym', $other);
        $item = $this->equipment($other);
        $this->getJson($this->url('exercises/'.$exercise->id))->assertNotFound();
        $this->patchJson($this->url('exercises/'.$exercise->id), ['name' => 'No'])->assertNotFound();
        $this->patchJson($this->url('exercises/'.$exercise->id.'/status'), ['status' => 'archived'])->assertNotFound();
        $this->getJson($this->url('exercises').'?equipment_id='.$item->id)->assertNotFound();
        $this->getJson('/api/v1/gyms/'.$other->id.'/exercises')->assertNotFound();
    }

    public function test_invalid_filters_arrays_and_statuses_are_rejected(): void
    {
        $this->getJson($this->url('exercises').'?per_page=500&muscle=unknown')->assertUnprocessable();
        $this->getJson($this->url('equipment').'?status=broken')->assertUnprocessable();
        $data = $this->exerciseData();
        $data['coaching_cues'] = ['key' => 'Must be a list'];
        $this->postJson($this->url('exercises'), $data)->assertUnprocessable();
        $item = $this->equipment();
        $this->patchJson($this->url('equipment/'.$item->id.'/status'), ['status' => 'deleted'])->assertUnprocessable();
    }

    public function test_suspended_gym_inactive_membership_and_inactive_account_cannot_use_library(): void
    {
        $trainer = $this->person('trainer', null, ['status' => 'inactive']);
        $this->loginAs($trainer);
        $this->getJson($this->url('exercises'))->assertNotFound();
        $trainer->update(['status' => 'active']);
        $trainer->user->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson($this->url('exercises'))->assertForbidden();
        $this->loginAs($this->owner);
        $this->gym->forceFill(['status' => 'suspended'])->save();
        $this->getJson($this->url('equipment'))->assertForbidden();
        $this->postJson($this->url('exercises'), $this->exerciseData())->assertForbidden();
    }
}
