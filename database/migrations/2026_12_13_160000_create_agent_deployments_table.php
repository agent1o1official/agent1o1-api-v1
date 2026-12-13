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
        Schema::create('agent_deployments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('channel_account_id')->unique()->constrained('channel_accounts')->cascadeOnDelete();
            $table->string('status', 16)->default('active');
            $table->unsignedInteger('monthly_credit_limit')->nullable();
            $table->unsignedInteger('idle_minutes')->default(1440);
            $table->text('fallback_message')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('agent_threads', function (Blueprint $table): void {
            $table->foreignUuid('deployment_id')->nullable()->index()->constrained('agent_deployments')->nullOnDelete();
            $table->foreignUuid('channel_conversation_id')->nullable()->index()->constrained('channel_conversations')->nullOnDelete();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('agent_threads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('channel_conversation_id');
            $table->dropConstrainedForeignId('deployment_id');
        });

        Schema::dropIfExists('agent_deployments');
    }
};
