<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id');
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('type', 100);
            $table->string('title', 190);
            $table->text('body');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'recipient_user_id'], 'user_notifications_event_recipient_unique');
            $table->index(['recipient_user_id', 'read_at', 'created_at'], 'user_notifications_inbox_idx');
        });

        Schema::create('notification_outbox_receipts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->timestamp('processed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_outbox_receipts');
        Schema::dropIfExists('user_notifications');
    }
};
