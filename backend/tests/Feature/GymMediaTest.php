<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymMedia;
use App\Models\GymMembership;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class GymMediaTest extends TestCase
{
    use RefreshDatabase;
    private Gym $gym;
    private GymMembership $owner;
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gym = Gym::factory()->create();
        $this->owner = $this->person('owner');
        $this->loginAs($this->owner);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) { if (is_file($path)) { unlink($path); } }
        parent::tearDown();
    }

    private function person(string $role, ?Gym $gym = null, array $extra = []): GymMembership
    {
        return GymMembership::factory()->create(array_merge(['gym_id' => ($gym ?? $this->gym)->id, 'roles' => [$role]], $extra));
    }

    private function loginAs(GymMembership $person): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($person->user->createToken('media-test')->plainTextToken);
    }

    private function url(string $path): string { return '/api/v1/gyms/'.$this->gym->id.'/'.$path; }

    private function exercise(?Gym $gym = null, string $status = 'active'): GymExercise
    {
        return GymExercise::create(['gym_id' => ($gym ?? $this->gym)->id, 'name' => 'Demo '.bin2hex(random_bytes(4)), 'name_key' => bin2hex(random_bytes(8)),
            'primary_muscle' => 'chest', 'secondary_muscles' => [], 'exercise_type' => 'strength', 'difficulty' => 'beginner',
            'instructions' => 'Trainer instructions', 'coaching_cues' => [], 'status' => $status]);
    }

    private function equipment(?Gym $gym = null): GymEquipment
    {
        return GymEquipment::create(['gym_id' => ($gym ?? $this->gym)->id, 'name' => 'Bench', 'code' => 'EQ-'.strtoupper(bin2hex(random_bytes(4))), 'status' => 'available']);
    }

    private function file(string $bytes, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'fitnext-media-');
        file_put_contents($path, $bytes);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
    }

    private function image(): UploadedFile
    {
        return $this->file(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC'), 'photo.png');
    }

    private function video(): UploadedFile
    {
        return new UploadedFile(__DIR__.'/../Fixtures/demo.mp4', 'demo.mp4', null, UPLOAD_ERR_OK, true);
    }

    private function upload(string $target, int $id, ?UploadedFile $file = null)
    {
        return $this->post($this->url($target.'/'.$id.'/media'), ['file' => $file ?? $this->image(), 'label' => 'Demo'], ['Accept' => 'application/json']);
    }

    public function test_image_upload_is_private_and_has_no_internal_path_in_response(): void
    {
        $id = $this->upload('exercises', $this->exercise()->id)->assertCreated()->assertJsonPath('data.kind', 'image')
            ->assertJsonPath('data.is_primary', true)->assertJsonMissingPath('data.path')->json('data.id');
        $media = GymMedia::findOrFail($id);
        $this->assertStringStartsWith('fitnext-media/'.$this->gym->id.'/', $media->path);
        Storage::disk('local')->assertExists($media->path);
        $this->getJson($this->url('media/'.$id.'/content'))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_real_mp4_upload_and_authenticated_content_response(): void
    {
        $id = $this->upload('exercises', $this->exercise()->id, $this->video())->assertCreated()->assertJsonPath('data.kind', 'video')->json('data.id');
        $this->getJson($this->url('media/'.$id.'/content'))->assertOk()->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_equipment_only_accepts_images(): void
    {
        $item = $this->equipment();
        $this->upload('equipment', $item->id, $this->video())->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('equipment', $item->id)->assertCreated();
        $this->assertDatabaseCount('gym_media', 1);
    }

    public function test_guest_and_member_cannot_read_private_media(): void
    {
        $exercise = $this->exercise();
        $id = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '');
        $this->getJson($this->url('media/'.$id.'/content'))->assertUnauthorized();
        $this->loginAs($this->person('member'));
        $this->getJson($this->url('media/'.$id.'/content'))->assertForbidden();
        $this->getJson($this->url('exercises/'.$exercise->id.'/media'))->assertForbidden();
        $this->upload('exercises', $exercise->id)->assertForbidden();
    }

    public function test_trainer_manages_exercise_media_but_only_reads_equipment_media(): void
    {
        $equipment = $this->equipment();
        $equipmentMedia = $this->upload('equipment', $equipment->id)->assertCreated()->json('data.id');
        $exercise = $this->exercise();
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('media/'.$equipmentMedia.'/content'))->assertOk();
        $this->upload('equipment', $equipment->id)->assertForbidden();
        $this->deleteJson($this->url('media/'.$equipmentMedia))->assertForbidden();
        $this->putJson($this->url('media/'.$equipmentMedia.'/primary'))->assertForbidden();
        $id = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $this->deleteJson($this->url('media/'.$id))->assertNoContent();
    }

    public function test_cross_gym_parent_uploads_and_media_ids_are_blocked(): void
    {
        $other = Gym::factory()->create();
        $exercise = $this->exercise($other);
        $this->upload('exercises', $exercise->id)->assertNotFound();
        $ownExercise = $this->exercise();
        $id = $this->upload('exercises', $ownExercise->id)->assertCreated()->json('data.id');
        $this->loginAs($this->person('owner', $other));
        $prefix = '/api/v1/gyms/'.$other->id.'/media/'.$id;
        $this->getJson($prefix.'/content')->assertNotFound();
        $this->deleteJson($prefix)->assertNotFound();
        $this->putJson($prefix.'/primary')->assertNotFound();
    }

    public function test_svg_and_disguised_executable_or_text_are_rejected(): void
    {
        $exercise = $this->exercise();
        $this->upload('exercises', $exercise->id, $this->file('<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'image.svg'))->assertUnprocessable();
        $this->upload('exercises', $exercise->id, $this->file('<?php echo "bad";', 'photo.png'))->assertUnprocessable();
        $this->assertDatabaseCount('gym_media', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_oversized_image_and_video_are_rejected(): void
    {
        $exercise = $this->exercise();
        $this->upload('exercises', $exercise->id, UploadedFile::fake()->create('huge.mp4', 51201, 'video/mp4'))->assertUnprocessable();
        $this->upload('exercises', $exercise->id, UploadedFile::fake()->create('huge.png', 5121, 'image/png'))->assertUnprocessable();
        $this->assertDatabaseCount('gym_media', 0);
    }

    public function test_upload_cannot_supply_storage_or_identity_fields(): void
    {
        $this->post($this->url('exercises/'.$this->exercise()->id.'/media'), ['file' => $this->image(), 'path' => '../outside.php', 'uploaded_by' => 999], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('gym_media', 0);
    }

    public function test_primary_is_unique_per_media_kind_and_can_be_changed(): void
    {
        $exercise = $this->exercise();
        $one = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $two = $this->upload('exercises', $exercise->id)->assertCreated()->assertJsonPath('data.is_primary', false)->json('data.id');
        $this->upload('exercises', $exercise->id, $this->video())->assertCreated()->assertJsonPath('data.is_primary', true);
        $this->putJson($this->url('media/'.$two.'/primary'))->assertOk()->assertJsonPath('data.is_primary', true);
        $this->putJson($this->url('media/'.$two.'/primary'))->assertOk();
        $this->assertTrue(GymMedia::findOrFail($two)->is_primary);
        $this->assertFalse(GymMedia::findOrFail($one)->is_primary);
        $this->assertSame(2, GymMedia::where('is_primary', true)->count());
    }

    public function test_delete_removes_file_and_promotes_remaining_primary(): void
    {
        $exercise = $this->exercise();
        $one = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $two = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $path = GymMedia::findOrFail($one)->path;
        $this->deleteJson($this->url('media/'.$one))->assertNoContent();
        Storage::disk('local')->assertMissing($path);
        $this->getJson($this->url('media/'.$one.'/content'))->assertNotFound();
        $this->assertTrue(GymMedia::findOrFail($two)->is_primary);
        $this->getJson($this->url('exercises/'.$exercise->id.'/media'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_archived_target_blocks_upload_and_trainer_reads_but_owner_can_delete(): void
    {
        $exercise = $this->exercise();
        $id = $this->upload('exercises', $exercise->id)->assertCreated()->json('data.id');
        $exercise->update(['status' => 'archived']);
        $this->upload('exercises', $exercise->id)->assertStatus(409);
        $this->loginAs($this->person('trainer'));
        $this->getJson($this->url('media/'.$id.'/content'))->assertNotFound();
        $this->loginAs($this->owner);
        $this->deleteJson($this->url('media/'.$id))->assertNoContent();
    }

    public function test_limit_of_ten_active_files_per_target(): void
    {
        $exercise = $this->exercise();
        for ($i = 0; $i < 10; $i++) { $this->upload('exercises', $exercise->id)->assertCreated(); }
        $this->upload('exercises', $exercise->id)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('gym_media', 10);
    }

    public function test_missing_physical_file_returns_not_found(): void
    {
        $id = $this->upload('exercises', $this->exercise()->id)->assertCreated()->json('data.id');
        Storage::disk('local')->delete(GymMedia::findOrFail($id)->path);
        $this->getJson($this->url('media/'.$id.'/content'))->assertNotFound();
    }

    public function test_failed_disk_write_does_not_leave_active_metadata(): void
    {
        $exercise = $this->exercise();
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);
        $this->upload('exercises', $exercise->id)->assertStatus(500);
        $this->assertDatabaseCount('gym_media', 0);
    }

    public function test_failed_file_deletion_is_hidden_immediately_and_retried_by_cleanup_command(): void
    {
        $id = $this->upload('exercises', $this->exercise()->id)->assertCreated()->json('data.id');
        $path = GymMedia::findOrFail($id)->path;
        $manager = Storage::getFacadeRoot();
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('exists')->once()->andReturn(true);
        $disk->shouldReceive('delete')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);
        $this->deleteJson($this->url('media/'.$id))->assertNoContent();
        $this->assertNotNull(GymMedia::onlyTrashed()->find($id));
        Storage::swap($manager);
        $this->getJson($this->url('media/'.$id.'/content'))->assertNotFound();
        $this->artisan('fitnext:purge-deleted-media')->assertExitCode(0);
        Storage::disk('local')->assertMissing($path);
        $this->assertNull(GymMedia::withTrashed()->find($id));
    }
}
