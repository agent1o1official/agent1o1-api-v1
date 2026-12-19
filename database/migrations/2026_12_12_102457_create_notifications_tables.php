<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('event_key');
            $table->string('category', 40);
            $table->string('severity', 20);
            $table->string('group_key')->nullable();
            $table->unsignedInteger('group_count')->default(1);
            $table->uuidMorphs('notifiable');
            $table->uuid('workspace_id')->nullable()->index();
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'archived_at', 'occurred_at'], 'notifications_inbox_index');
            $table->index(['notifiable_id', 'read_at'], 'notifications_unread_index');
            $table->index(['notifiable_id', 'group_key'], 'notifications_group_index');
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id', 'key']);
        });

        Schema::create('account_notification_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_notification_preferences');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
