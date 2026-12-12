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
        Schema::create('kmj_mail_draft_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('message_id')->constrained('kmj_mail_messages')->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_key');
            $table->text('encrypted_name');
            $table->string('mime', 80);
            $table->unsignedInteger('byte_size');
            $table->char('sha256', 64);
            $table->longText('encrypted_bytes');
            $table->timestamp('scanned_at');
            $table->timestamps();
            $table->unique(['message_id', 'client_key'], 'kmj_mail_attachment_request_unique');
            $table->index(['owner_user_id', 'message_id'], 'kmj_mail_attachment_owner_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('kmj_mail_draft_attachments')->exists()) {
            throw new RuntimeException('Private attachment data must be preserved before schema rollback.');
        }

        Schema::dropIfExists('kmj_mail_draft_attachments');
    }
};
