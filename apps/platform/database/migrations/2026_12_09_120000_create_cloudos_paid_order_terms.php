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
            $table->foreign('prepared_by_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['organization_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloudos_paid_order_terms');
    }
};
