<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 50);
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->string('status', 20)->default('available');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['gym_id', 'code'], 'gym_equipment_code_unique');
            $table->index(['gym_id', 'status']);
        });
        Schema::create('gym_exercises', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('name_key', 150);
            $table->string('primary_muscle', 40);
            $table->json('secondary_muscles');
            $table->string('exercise_type', 20);
            $table->string('difficulty', 20);
            $table->text('instructions');
            $table->json('coaching_cues');
            $table->string('image_url', 2048)->nullable();
            $table->string('demo_url', 2048)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['gym_id', 'name_key'], 'gym_exercise_name_unique');
            $table->index(['gym_id', 'status', 'primary_muscle'], 'gym_exercise_filter_index');
        });
        Schema::create('gym_exercise_equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exercise_id')->constrained('gym_exercises')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('gym_equipment')->cascadeOnDelete();
            $table->unique(['exercise_id', 'equipment_id'], 'gym_exercise_equipment_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_exercise_equipment');
        Schema::dropIfExists('gym_exercises');
        Schema::dropIfExists('gym_equipment');
    }
};
