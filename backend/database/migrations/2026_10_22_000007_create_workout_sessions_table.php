<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('gym_memberships')->restrictOnDelete();
            $table->foreignId('schedule_id')->unique()->constrained('workout_schedules')->restrictOnDelete();
            $table->foreignId('version_id')->constrained('member_plan_versions')->restrictOnDelete();
            $table->date('workout_date');
            $table->string('timezone', 64);
            $table->unsignedInteger('schedule_revision');
            $table->string('status', 20)->default('in_progress');
            $table->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->json('workout_snapshot');
            $table->json('set_results');
            $table->text('notes')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['member_id', 'active_slot'], 'workout_session_member_active_unique');
            $table->index(['gym_id', 'member_id', 'workout_date'], 'workout_session_history_index');
        });
    }
    public function down(): void { Schema::dropIfExists('workout_sessions'); }
};
