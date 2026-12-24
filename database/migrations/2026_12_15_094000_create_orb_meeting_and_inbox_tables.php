<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Run the migrations. */
    public function up(): void
    {
        Schema::table('orb_tasks', function (Blueprint $table): void {
            $table->json('options')->nullable();
        });

        Schema::create('orb_meeting_preps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('orb_tasks')->cascadeOnDelete();
            $table->string('event_key', 64);
            $table->string('title');
            $table->timestamp('starts_at');
            $table->foreignUuid('run_id')->nullable()->constrained('runs')->nullOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'event_key']);
        });

        Schema::create('orb_inboxes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('app', 20)->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('draft_replies')->default(true);
            $table->boolean('known_senders_only')->default(true);
            $table->boolean('skip_labelled')->default(true);
            $table->text('drafting_instructions')->nullable();
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id']);
            $table->index(['enabled', 'last_checked_at']);
        });

        Schema::create('orb_inbox_labels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inbox_id')->constrained('orb_inboxes')->cascadeOnDelete();
            $table->string('key', 32)->nullable();
            $table->string('name', 60);
            $table->string('definition', 500);
            $table->string('color', 20)->nullable();
            $table->boolean('archives')->default(false);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('provider_label_id')->nullable();
            $table->timestamps();

            $table->unique(['inbox_id', 'name']);
        });

        Schema::create('orb_inbox_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inbox_id')->constrained('orb_inboxes')->cascadeOnDelete();
            $table->string('provider_message_id');
            $table->string('thread_id')->nullable();
            $table->string('from')->nullable();
            $table->string('subject')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('status', 16);
            $table->json('labels')->nullable();
            $table->boolean('archived')->default(false);
            $table->string('note')->nullable();
            $table->text('reply')->nullable();
            $table->string('reply_status', 16)->nullable();
            $table->string('draft_id')->nullable();
            $table->string('draft_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(['inbox_id', 'provider_message_id']);
            $table->index(['inbox_id', 'thread_id']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('orb_inbox_messages');
        Schema::dropIfExists('orb_inbox_labels');
        Schema::dropIfExists('orb_inboxes');
        Schema::dropIfExists('orb_meeting_preps');

        Schema::table('orb_tasks', function (Blueprint $table): void {
            $table->dropColumn('options');
        });
    }
};
