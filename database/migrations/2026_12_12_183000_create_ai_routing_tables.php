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
        Schema::create('ai_provider_pauses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider')->unique();
            $table->string('reason', 500);
            $table->timestamp('paused_at');
            $table->timestamps();
        });

        Schema::create('ai_endpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 40)->unique();
            $table->string('name');
            $table->string('base_url');
            $table->text('api_key')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('workspace_requests_per_minute')->nullable();
            $table->unsignedInteger('total_requests_per_minute')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_model_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('default_model_catalog_id')->nullable()->constrained('model_catalog')->nullOnDelete();
            $table->json('allowed_model_catalog_ids')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_model_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('model_catalog_id')->constrained('model_catalog')->cascadeOnDelete();
            $table->foreignUuid('model_route_id')->nullable()->constrained('model_routes')->nullOnDelete();
            $table->string('own_key_provider', 60)->nullable();
            $table->boolean('strict')->default(false);
            $table->foreignUuid('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'model_catalog_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_model_preferences');
        Schema::dropIfExists('workspace_model_settings');
        Schema::dropIfExists('ai_endpoints');
        Schema::dropIfExists('ai_provider_pauses');
    }
};
