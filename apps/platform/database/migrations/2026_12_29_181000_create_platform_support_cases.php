<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_support_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('requester_user_id')->constrained('users')->restrictOnDelete();
            $table->text('encrypted_summary');
            $table->string('status', 16);
            $table->unsignedInteger('revision');
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('assignee_revision')->nullable();
            $table->timestampsTz();
            $table->index(['organization_id', 'order_id']);
            $table->index(['assignee_user_id', 'status']);
        });
        Schema::create('platform_support_case_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('case_id')->constrained('platform_support_cases')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->unsignedInteger('revision');
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['case_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_support_case_events');
        Schema::dropIfExists('platform_support_cases');
    }
};
