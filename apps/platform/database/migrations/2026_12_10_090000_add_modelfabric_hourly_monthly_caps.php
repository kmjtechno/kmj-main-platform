<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_providers', function (Blueprint $table): void {
            $table->unsignedInteger('hourly_request_cap')->nullable();
            $table->unsignedInteger('monthly_request_cap')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_providers', function (Blueprint $table): void {
            $table->dropColumn(['hourly_request_cap', 'monthly_request_cap']);
        });
    }
};
