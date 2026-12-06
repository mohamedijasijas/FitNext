<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GymLibraryService
{
    public const MUSCLES = ['chest', 'back', 'shoulders', 'biceps', 'triceps', 'forearms', 'core', 'glutes', 'quadriceps', 'hamstrings', 'calves', 'full_body'];
    public const TYPES = ['strength', 'cardio', 'mobility', 'balance'];
    public const DIFFICULTIES = ['beginner', 'intermediate', 'advanced'];
    public const EQUIPMENT_STATUSES = ['available', 'unavailable', 'maintenance', 'archived'];

    // Module 02 also locks this gym row. Re-read membership after acquiring it.
    private function lockActor(Gym $gym, User $actor, array $roles): void
    {
        $locked = Gym::whereKey($gym->id)->lockForUpdate()->firstOrFail();
        $membership = GymMembership::where('gym_id', $gym->id)->where('user_id', $actor->id)->first();
        abort_unless($locked->status === 'active' && $actor->fresh()?->is_active, 403);
        abort_unless($membership && $membership->status === 'active' && $membership->hasAnyRole($roles), 403);
    }

    public function equipment(Gym $gym, int $id): GymEquipment
    {
        return GymEquipment::where('gym_id', $gym->id)->findOrFail($id);
    }

    public function exercise(Gym $gym, int $id): GymExercise
    {
        return GymExercise::where('gym_id', $gym->id)->findOrFail($id);
    }

    public function saveEquipment(Gym $gym, User $actor, array $data, ?int $id = null): GymEquipment
    {
        return DB::transaction(function () use ($gym, $actor, $data, $id): GymEquipment {
            $this->lockActor($gym, $actor, ['owner', 'admin']);
            $item = $id === null ? new GymEquipment : $this->equipment($gym, $id);
            if (isset($data['code'])) {
                $exists = GymEquipment::where('gym_id', $gym->id)->where('code', $data['code']);
                if ($id !== null) { $exists->where('id', '!=', $id); }
                if ($exists->exists()) {
                    throw ValidationException::withMessages(['code' => ['This equipment code is already in use in this gym.']]);
                }
            }
            $item->fill($data);
            if ($id === null) {
                $item->fill(['gym_id' => $gym->id, 'status' => 'available', 'created_by' => $actor->id]);
            }
            $item->save();

            return $item->refresh();
        }, 3);
    }

    public function equipmentStatus(Gym $gym, User $actor, int $id, string $status): GymEquipment
    {
        return DB::transaction(function () use ($gym, $actor, $id, $status): GymEquipment {
            $this->lockActor($gym, $actor, ['owner', 'admin']);
            $item = $this->equipment($gym, $id);
            $item->update(['status' => $status]);

            return $item;
        }, 3);
    }

    public function saveExercise(Gym $gym, User $actor, array $data, ?int $id = null): GymExercise
    {
        return DB::transaction(function () use ($gym, $actor, $data, $id): GymExercise {
            $this->lockActor($gym, $actor, ['owner', 'admin', 'trainer']);
            $item = $id === null ? new GymExercise : $this->exercise($gym, $id);
            if ($id !== null) {
                abort_if($item->status === 'archived', 409, 'Restore the exercise before editing.');
            }
            if (isset($data['name'])) {
                $data['name_key'] = mb_strtolower($data['name']);
                $exists = GymExercise::where('gym_id', $gym->id)->where('name_key', $data['name_key']);
                if ($id !== null) { $exists->where('id', '!=', $id); }
                if ($exists->exists()) {
                    throw ValidationException::withMessages(['name' => ['An exercise with this name already exists in this gym, including archived entries.']]);
                }
            }
            $primary = $data['primary_muscle'] ?? $item->primary_muscle;
            $secondary = $data['secondary_muscles'] ?? $item->secondary_muscles ?? [];
            if (in_array($primary, $secondary, true)) {
                throw ValidationException::withMessages(['secondary_muscles' => ['The primary muscle cannot also be a secondary muscle.']]);
            }
            $equipmentIds = $data['equipment_ids'] ?? null;
            unset($data['equipment_ids']);
            if ($equipmentIds !== null) {
                $valid = GymEquipment::where('gym_id', $gym->id)->where('status', '!=', 'archived')->whereIn('id', $equipmentIds)->count();
                if ($valid !== count($equipmentIds)) {
                    throw ValidationException::withMessages(['equipment_ids' => ['Choose non-archived equipment from this gym only.']]);
                }
            }
            $item->fill($data);
            $item->updated_by = $actor->id;
            if ($id === null) {
                $item->fill(['gym_id' => $gym->id, 'status' => 'active', 'created_by' => $actor->id,
                    'secondary_muscles' => $secondary, 'coaching_cues' => $data['coaching_cues'] ?? []]);
            }
            $item->save();
            if ($equipmentIds !== null) {
                $item->equipment()->sync($equipmentIds);
            }

            return $item->refresh()->load('equipment');
        }, 3);
    }

    public function exerciseStatus(Gym $gym, User $actor, int $id, string $status): GymExercise
    {
        return DB::transaction(function () use ($gym, $actor, $id, $status): GymExercise {
            $this->lockActor($gym, $actor, ['owner', 'admin']);
            $item = $this->exercise($gym, $id);
            $item->update(['status' => $status, 'updated_by' => $actor->id]);

            return $item->load('equipment');
        }, 3);
    }
}
