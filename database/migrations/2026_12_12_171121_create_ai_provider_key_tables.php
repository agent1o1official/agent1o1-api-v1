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
        Schema::create('ai_provider_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('execution_provider');
            $table->string('scope')->default('team');
            $table->boolean('is_default')->default(false);
            $table->string('name')->nullable();
            $table->text('data');
            $table->string('auth_method')->default('api_key');
            $table->timestamp('token_expires_at')->nullable();
            $table->string('key_hint', 32)->nullable();
            $table->string('validation_status')->default('unvalidated');
            $table->string('validation_message', 500)->nullable();
            $table->timestamp('last_validated_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'execution_provider']);
        });

        Schema::create('ai_provider_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider')->unique();
            $table->boolean('byok_enabled')->default(true);
            $table->boolean('connect_enabled')->nullable();
            $table->boolean('featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->nullable();
            $table->string('free_tier_note', 200)->nullable();
            $table->string('disabled_message', 300)->nullable();
            $table->text('connect_client_id')->nullable();
            $table->text('connect_client_secret')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_provider_connect_states', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('execution_provider');
            $table->string('scope');
            $table->string('state_hash', 64)->unique();
            $table->text('code_verifier');
            $table->string('redirect_uri', 2048);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('workspace_ai_key_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('platform_usage')->default('when_no_key');
            $table->boolean('allow_personal_keys')->default(true);
            $table->boolean('team_keys_cover_personal_assistants')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_ai_key_policies');
        Schema::dropIfExists('ai_provider_connect_states');
        Schema::dropIfExists('ai_provider_settings');
        Schema::dropIfExists('ai_provider_credentials');
    }
};
