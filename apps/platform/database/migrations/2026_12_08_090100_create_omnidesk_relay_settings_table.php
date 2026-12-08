<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('omnidesk_relay_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('relay_enabled')->default(false);
            $table->string('relay_url', 255)->nullable();
            $table->boolean('relay_lite_mode')->default(false);
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('omnidesk_relay_settings');
    }
};
