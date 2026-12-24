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
        Schema::create('orb_threads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);
            $table->string('title')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('runtime_session_id')->nullable()->constrained('runtime_sessions')->nullOnDelete();
            $table->foreignUuid('reply_to_conversation_id')->nullable()->constrained('channel_conversations')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'kind']);
        });

        Schema::create('orb_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('thread_id')->constrained('orb_threads')->cascadeOnDelete();
            $table->string('role', 8);
            $table->string('kind', 16)->default('text');
            $table->longText('content');
            $table->json('card')->nullable();
            $table->json('attachments')->nullable();
            $table->string('source', 16);
            $table->uuid('runtime_turn_id')->nullable()->index();
            $table->boolean('failed')->default(false);
            $table->timestamps();

            $table->index(['thread_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orb_messages');
        Schema::dropIfExists('orb_threads');
    }
};
