<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('goal', 200)->nullable();
            $table->string('difficulty', 20)->default('beginner');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['gym_id', 'status']);
        });
        Schema::create('workout_template_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('template_id')->constrained('workout_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 100);
            $table->boolean('is_rest_day')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['template_id', 'position'], 'workout_day_position_unique');
        });
        Schema::create('workout_template_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('day_id')->constrained('workout_template_days')->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained('gym_exercises')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('superset_key', 20)->nullable();
            $table->text('notes')->nullable();
            $table->json('exercise_snapshot')->nullable();
            $table->timestamps();
            $table->unique(['day_id', 'position'], 'workout_entry_position_unique');
        });
        Schema::create('workout_template_sets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('workout_template_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('set_type', 20)->default('working');
            $table->string('target_type', 10);
            $table->unsignedSmallInteger('reps_min')->nullable();
            $table->unsignedSmallInteger('reps_max')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->decimal('weight', 8, 2)->nullable();
            $table->string('weight_unit', 5)->nullable();
            $table->string('weight_mode', 20)->nullable();
            $table->string('weight_note', 100)->nullable();
            $table->unsignedSmallInteger('rest_seconds');
            $table->timestamps();
            $table->unique(['entry_id', 'position'], 'workout_set_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_template_sets');
        Schema::dropIfExists('workout_template_entries');
        Schema::dropIfExists('workout_template_days');
        Schema::dropIfExists('workout_templates');
    }
};
