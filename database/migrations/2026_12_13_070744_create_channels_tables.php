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
        Schema::create('channel_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name');
            $table->string('external_id')->nullable();
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->string('webhook_secret', 64);
            $table->string('destination', 40)->nullable();
            $table->string('destination_id', 64)->nullable();
            $table->string('status', 16)->default('active');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['kind', 'external_id']);
            $table->index(['workspace_id', 'kind']);
        });

        Schema::create('channel_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('channel_accounts')->cascadeOnDelete();
            $table->string('external_user_id');
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'external_user_id']);
        });

        Schema::create('channel_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('account_id')->constrained('channel_accounts')->cascadeOnDelete();
            $table->foreignUuid('identity_id')->nullable()->constrained('channel_identities')->nullOnDelete();
            $table->string('thread_key');
            $table->string('destination', 40)->nullable();
            $table->string('destination_id', 64)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_outbound_at')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'thread_key']);
            $table->index(['destination', 'destination_id']);
        });

        Schema::create('channel_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('channel_accounts')->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained('channel_conversations')->cascadeOnDelete();
            $table->string('direction', 8);
            $table->string('idempotency_key')->unique();
            $table->string('external_message_id')->nullable()->index();
            $table->string('status', 16);
            $table->longText('text')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('channel_messages');
        Schema::dropIfExists('channel_conversations');
        Schema::dropIfExists('channel_identities');
        Schema::dropIfExists('channel_accounts');
    }
};
