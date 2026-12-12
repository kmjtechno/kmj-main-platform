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
        Schema::create('ai_model_device_token_bindings', function (Blueprint $table): void {
            $table->uuid('token_id')->primary();
            $table->uuid('consent_id');
            $table->uuid('activation_id');
            $table->char('scope_sha256', 64);
            $table->char('credential_binding_sha256', 64);
            $table->timestamp('created_at');

            $table->foreign('token_id')->references('id')->on('ai_model_tokens')->cascadeOnDelete();
            $table->foreign('consent_id')->references('id')->on('ai_model_device_consents')->restrictOnDelete();
            $table->index('consent_id');
        });
    }

    public function down(): void
    {
        // Never turn a bound credential into a general-purpose token on rollback.
        DB::table('ai_model_tokens')->whereIn('id', DB::table('ai_model_device_token_bindings')->select('token_id'))
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
        Schema::dropIfExists('ai_model_device_token_bindings');
    }
};
