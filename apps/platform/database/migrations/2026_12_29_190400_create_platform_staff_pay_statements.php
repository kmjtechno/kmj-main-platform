<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff_pay_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_user_id')->constrained('platform_staff_members', 'user_id')->restrictOnDelete();
            $table->string('period', 7);
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('deduction_minor');
            $table->string('status', 12);
            $table->unsignedInteger('revision');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['staff_user_id', 'period']);
            $table->index(['staff_user_id', 'status', 'period'], 'staff_pay_statement_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_staff_pay_statements');
    }
};
