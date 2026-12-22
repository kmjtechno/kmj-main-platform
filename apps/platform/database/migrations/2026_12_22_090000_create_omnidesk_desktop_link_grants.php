<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('omnidesk_desktop_link_grants', function (Blueprint $table): void {
            $table->string('code_sha256', 64)->primary();
            $table->string('state_sha256', 64)->unique();
            $table->unsignedBigInteger('user_id');
            $table->uuid('organization_id');
            $table->uuid('license_id');
            $table->string('code_challenge', 43);
            $table->string('device_public_key', 43);
            $table->string('device_fingerprint', 71);
            $table->string('installation_id', 128);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('omnidesk_desktop_link_grants');
    }
};
