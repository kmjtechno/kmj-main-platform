<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_webhook_events', function (Blueprint $table): void {
            $table->char('verifier_revision', 64)->nullable();
            $table->index(['provider', 'verifier_revision'], 'payment_webhook_verifier_revision_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payment_webhook_events', function (Blueprint $table): void {
            $table->dropIndex('payment_webhook_verifier_revision_idx');
            $table->dropColumn('verifier_revision');
        });
    }
};
