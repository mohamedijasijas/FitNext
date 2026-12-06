<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gyms', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 80)->unique();
            $table->string('timezone', 64)->default('Asia/Colombo');
            $table->char('country_code', 2)->default('LK');
            $table->string('address', 500)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('gyms'); }
};
