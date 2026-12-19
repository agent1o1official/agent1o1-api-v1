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
        Schema::create('orb_reply_watches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('mail_thread_id', 512);
            $table->string('subject')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->default('waiting');
            $table->timestamp('remind_at');
            $table->timestamps();

            $table->index(['status', 'remind_at']);
            $table->index(['workspace_id', 'user_id', 'status']);
        });

        Schema::table('orb_threads', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('orb_threads', function (Blueprint $table): void {
            $table->dropIndex(['expires_at']);
            $table->dropColumn('expires_at');
        });

        Schema::dropIfExists('orb_reply_watches');
    }
};
