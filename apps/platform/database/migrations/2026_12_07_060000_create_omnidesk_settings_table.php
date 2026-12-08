<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('omnidesk_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('relay_enabled')->default(false);
            $table->string('relay_url')->nullable();
            $table->boolean('relay_lite_mode')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('omnidesk_settings');
    }
};
