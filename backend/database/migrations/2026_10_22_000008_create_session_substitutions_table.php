<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('session_substitutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_id')->constrained('workout_sessions')->restrictOnDelete();
            $table->unsignedSmallInteger('exercise_position');
            $table->foreignId('source_exercise_id')->constrained('gym_exercises')->restrictOnDelete();
            $table->foreignId('alternative_exercise_id')->constrained('gym_exercises')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 30);
            $table->text('notes')->nullable();
            $table->json('original_entry');
            $table->json('replacement_entry');
            $table->timestamp('changed_at');
            $table->unique(['session_id', 'exercise_position'], 'session_substitution_position_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('session_substitutions'); }
};
