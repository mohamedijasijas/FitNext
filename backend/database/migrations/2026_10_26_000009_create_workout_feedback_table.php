<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('workout_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('gym_memberships')->restrictOnDelete();
            $table->foreignId('session_id')->unique()->constrained('workout_sessions')->restrictOnDelete();
            $table->string('difficulty', 20);
            $table->unsignedTinyInteger('effort');
            $table->boolean('needs_help')->default(false);
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->text('reply')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['gym_id', 'status']);
            $table->index(['gym_id', 'member_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('workout_feedback'); }
};
