<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_model_device_consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->uuid('activation_id');
            $table->string('device_id', 64);
            $table->string('project_id', 64);
            $table->string('source_scope_sha256', 64);
            $table->unsignedBigInteger('approved_by');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('activation_id')->references('id')->on('kslp_activations')->restrictOnDelete();
            $table->index(['activation_id', 'revoked_at', 'expires_at']);
            $table->index(['tenant_id', 'device_id', 'project_id'], 'ai_model_device_consent_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_model_device_consents');
    }
};
