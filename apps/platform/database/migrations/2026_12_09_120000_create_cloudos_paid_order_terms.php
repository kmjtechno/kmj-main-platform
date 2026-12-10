<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloudos_paid_order_terms', function (Blueprint $table): void {
            $table->uuid('order_id')->primary();
            $table->uuid('organization_id');
            $table->uuid('product_id');
            $table->uuid('entitlement_id')->nullable()->unique();
            $table->uuid('previous_order_id')->nullable()->unique();
            $table->string('transition', 24)->default('standard');
            $table->unsignedBigInteger('prepared_by_user_id');
            $table->string('plan', 32);
            $table->string('period', 16);
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->char('confirmation_sha256', 64);
            $table->string('reason', 500);
            $table->timestampTz('created_at');
            $table->foreign('order_id')->references('id')->on('commerce_orders')->restrictOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('entitlement_id')->references('id')->on('entitlements')->restrictOnDelete();
            $table->foreign('prepared_by_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['organization_id', 'product_id']);
        });
        // PostgreSQL requires the referenced primary key to exist before adding a self-reference.
        Schema::table('cloudos_paid_order_terms', function (Blueprint $table): void {
            $table->foreign('previous_order_id')->references('order_id')->on('cloudos_paid_order_terms')->restrictOnDelete();
        });
        Schema::table('kslp_licenses', function (Blueprint $table): void {
            $table->uuid('commercial_order_id')->nullable()->unique();
            $table->foreign('commercial_order_id')->references('order_id')->on('cloudos_paid_order_terms')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kslp_licenses', function (Blueprint $table): void {
            $table->dropForeign(['commercial_order_id']);
            $table->dropUnique(['commercial_order_id']);
            $table->dropColumn('commercial_order_id');
        });
        Schema::dropIfExists('cloudos_paid_order_terms');
    }
};
