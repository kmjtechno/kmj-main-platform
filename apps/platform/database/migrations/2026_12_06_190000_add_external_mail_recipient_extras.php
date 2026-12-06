<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kmj_mail_messages', function (Blueprint $table): void {
            // Only the sender's private message/draft owns this bounded set.
            // Null represents the existing single-recipient message format.
            $table->text('external_recipient_extras')->nullable();
        });
    }

    public function down(): void
    {
        // Never silently lose blind-copy routing on a schema rollback.
        if (DB::table('kmj_mail_messages')->whereNotNull('external_recipient_extras')->exists()) {
            throw new RuntimeException('Mail recipient metadata must be preserved before rollback.');
        }

        Schema::table('kmj_mail_messages', function (Blueprint $table): void {
            $table->dropColumn('external_recipient_extras');
        });
    }
};
