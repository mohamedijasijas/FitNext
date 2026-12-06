<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_person_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_id')->unique()->constrained('gym_memberships')->cascadeOnDelete();
            $table->string('display_name', 150);
            $table->string('phone', 30)->nullable();
            $table->text('staff_notes')->nullable();
            $table->timestamps();
        });
        Schema::create('trainer_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->unique()->constrained('gym_memberships')->cascadeOnDelete();
            $table->foreignId('trainer_id')->nullable()->constrained('gym_memberships')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['gym_id', 'trainer_id']);
        });
        Schema::create('trainer_assignment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('gym_memberships')->cascadeOnDelete();
            $table->foreignId('previous_trainer_id')->nullable()->constrained('gym_memberships')->nullOnDelete();
            $table->foreignId('trainer_id')->nullable()->constrained('gym_memberships')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 100);
            $table->timestamp('created_at');
            $table->index(['gym_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trainer_assignment_events');
        Schema::dropIfExists('trainer_assignments');
        Schema::dropIfExists('gym_person_profiles');
    }
};
