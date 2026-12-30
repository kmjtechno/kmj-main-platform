<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_conversion_records', function (Blueprint $table): void {
            $table->uuid('enquiry_id')->primary();
            $table->uuid('order_id')->unique();
            $table->uuid('organization_id');
            $table->uuid('product_id');
            $table->unsignedBigInteger('buyer_user_id');
            $table->unsignedInteger('enquiry_revision');
            $table->unsignedBigInteger('approved_quote_sequence');
            $table->unsignedBigInteger('accepted_quote_sequence');
            $table->unsignedBigInteger('confirmation_sequence');
            $table->string('invoice_reference', 80)->unique();
            $table->char('currency', 3);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('recorded_by_user_id');
            $table->timestampTz('created_at');
            $table->foreign('enquiry_id')->references('id')->on('sales_enquiries')->restrictOnDelete();
            $table->foreign('order_id')->references('id')->on('commerce_orders')->restrictOnDelete();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_conversion_records');
    }
};
