<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kslp_signing_keys') && ! Schema::hasColumn('kslp_signing_keys', 'encrypted_private_key')) {
            Schema::table('kslp_signing_keys', function (Blueprint $table): void {
                $table->text('encrypted_private_key')->nullable();
            });
        }

        if (! Schema::hasTable('kslp_product_plans')) {
            Schema::create('kslp_product_plans', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('product_slug', 120)->index();
                $table->string('product_id', 64)->index();
                $table->string('plan_code', 64);
                $table->string('display_name', 120);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['product_slug', 'plan_code'], 'kslp_product_plans_slug_code_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kslp_product_plans');

        if (Schema::hasTable('kslp_signing_keys') && Schema::hasColumn('kslp_signing_keys', 'encrypted_private_key')) {
            Schema::table('kslp_signing_keys', function (Blueprint $table): void {
                $table->dropColumn('encrypted_private_key');
            });
        }
    }
};
