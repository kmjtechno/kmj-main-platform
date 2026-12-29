<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_user_id')->constrained('platform_staff_members', 'user_id')->restrictOnDelete();
            $table->date('work_date');
            $table->timestampTz('checked_in_at');
            $table->timestampTz('checked_out_at')->nullable();
            $table->unsignedInteger('revision');
            $table->unique(['staff_user_id', 'work_date']);
        });

        Schema::create('platform_staff_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_user_id')->constrained('platform_staff_members', 'user_id')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16);
            $table->unsignedInteger('revision');
            $table->timestampsTz();
            $table->index(['staff_user_id', 'status', 'starts_on', 'ends_on'], 'staff_leave_overlap_index');
        });

        Schema::create('platform_staff_leave_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('platform_staff_leave_requests')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->unsignedInteger('revision');
            $table->timestampTz('created_at');
            $table->unique(['leave_request_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_staff_leave_events');
        Schema::dropIfExists('platform_staff_leave_requests');
        Schema::dropIfExists('platform_staff_attendance');
    }
};
