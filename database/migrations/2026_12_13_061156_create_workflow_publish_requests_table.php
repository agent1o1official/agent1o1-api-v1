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
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->boolean('require_publish_approval')->default(false);
        });

        Schema::create('workflow_publish_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16);
            $table->text('notes')->nullable();
            $table->json('graph');
            $table->json('editor_graph');
            $table->string('graph_fingerprint', 64);
            $table->foreignUuid('base_version_id')->nullable()->constrained('workflow_versions')->nullOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignUuid('published_version_id')->nullable()->constrained('workflow_versions')->nullOnDelete();
            $table->timestamps();

            $table->index(['workflow_id', 'status']);
            $table->index(['workspace_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_publish_requests');

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn('require_publish_approval');
        });
    }
};
