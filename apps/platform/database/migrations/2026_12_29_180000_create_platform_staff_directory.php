<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff_members', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('department', 80);
            $table->string('status', 16);
            $table->unsignedInteger('revision');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->index(['status', 'expires_at']);
        });

        Schema::create('platform_staff_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('department', 80);
            $table->unsignedInteger('revision');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_staff_events');
        Schema::dropIfExists('platform_staff_members');
    }
};
