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
            $table->char('attachment_manifest_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('kmj_mail_messages')->whereNotNull('attachment_manifest_sha256')->exists()) {
            throw new RuntimeException('Preserve submitted attachment manifests before rollback.');
        }

        Schema::table('kmj_mail_messages', function (Blueprint $table): void {
            $table->dropColumn('attachment_manifest_sha256');
        });
    }
};
