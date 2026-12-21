<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_enquiries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('product', 128);
            $table->string('intent', 32);
            $table->string('source', 24);
            $table->string('timeline', 24);
            $table->text('brief');
            $table->string('stage', 24)->default('new');
            $table->date('follow_up')->nullable();
            $table->text('draft')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['stage', 'follow_up']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_enquiries');
    }
};
