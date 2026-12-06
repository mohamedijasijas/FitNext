<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->unique()->constrained('gym_memberships')->restrictOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('next_version_no')->default(1);
            $table->timestamps();
        });
        Schema::create('member_plan_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained('member_plans')->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('name', 150);
            $table->string('status', 20)->default('draft');
            $table->unsignedTinyInteger('draft_slot')->nullable()->default(1);
            $table->foreignId('source_template_id')->nullable()->constrained('workout_templates')->nullOnDelete();
            $table->foreignId('source_version_id')->nullable()->constrained('member_plan_versions')->nullOnDelete();
            $table->json('document');
            $table->json('sources');
            $table->json('snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['plan_id', 'version_no'], 'member_plan_version_number_unique');
            $table->unique(['plan_id', 'draft_slot'], 'member_plan_one_draft_unique');
        });
        Schema::create('member_plan_activations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->unique()->constrained('member_plans')->cascadeOnDelete();
            $table->foreignId('version_id')->unique()->constrained('member_plan_versions')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_plan_activations');
        Schema::dropIfExists('member_plan_versions');
        Schema::dropIfExists('member_plans');
    }
};
