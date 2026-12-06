<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('target_type', 20);
            $table->unsignedBigInteger('target_id');
            $table->string('kind', 10);
            $table->string('label', 150)->nullable();
            $table->string('path')->unique();
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('size_bytes');
            $table->boolean('is_primary')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['gym_id', 'target_type', 'target_id'], 'gym_media_target_index');
        });
        Schema::create('gym_exercise_alternatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained('gym_exercises')->cascadeOnDelete();
            $table->foreignId('alternative_id')->constrained('gym_exercises')->cascadeOnDelete();
            $table->unsignedSmallInteger('priority')->default(10);
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamps();
            $table->unique(['exercise_id', 'alternative_id'], 'gym_alternative_pair_unique');
        });
        Schema::create('gym_exercise_restrictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('gym_memberships')->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained('gym_exercises')->cascadeOnDelete();
            $table->text('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['member_id', 'exercise_id'], 'gym_restriction_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_exercise_restrictions');
        Schema::dropIfExists('gym_exercise_alternatives');
        Schema::dropIfExists('gym_media');
    }
};
