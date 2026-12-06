<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('workout_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('gym_memberships')->restrictOnDelete();
            $table->date('workout_date');
            $table->foreignId('version_id')->constrained('member_plan_versions')->restrictOnDelete();
            $table->unsignedSmallInteger('day_position');
            $table->string('status', 20)->default('scheduled');
            $table->unsignedInteger('revision')->default(1);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['member_id', 'workout_date'], 'workout_schedule_member_date_unique');
            $table->index(['gym_id', 'workout_date']);
        });
    }
    public function down(): void { Schema::dropIfExists('workout_schedules'); }
};
