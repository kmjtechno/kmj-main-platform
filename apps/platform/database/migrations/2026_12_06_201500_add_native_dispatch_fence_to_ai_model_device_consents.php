<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_model_device_consents', function (Blueprint $table): void {
            $table->timestamp('native_dispatch_started_at')->nullable();
        });
    }

    public function down(): void
    {
        // Removing the fence must not rearm an already attempted consent.
        DB::table('ai_model_device_consents')->whereNotNull('native_dispatch_started_at')
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        Schema::table('ai_model_device_consents', function (Blueprint $table): void {
            $table->dropColumn('native_dispatch_started_at');
        });
    }
};
