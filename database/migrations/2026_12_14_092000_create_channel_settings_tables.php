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
        Schema::create('channel_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20)->unique();
            $table->string('status', 20)->default('enabled');
            $table->string('message', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('channel_status_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['kind', 'created_at']);
        });

        Schema::create('channel_beta_workspaces', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['kind', 'workspace_id']);
        });

        Schema::create('channel_interests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['kind', 'workspace_id', 'user_id']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('channel_interests');
        Schema::dropIfExists('channel_beta_workspaces');
        Schema::dropIfExists('channel_status_changes');
        Schema::dropIfExists('channel_settings');
    }
};
