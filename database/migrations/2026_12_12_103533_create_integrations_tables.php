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
        Schema::create('connectors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('color')->nullable();
            $table->string('category')->default('other');
            $table->string('auth_type');
            $table->json('fields');
            $table->json('oauth')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('connector_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('connector_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('scope')->default('team');
            $table->boolean('is_default')->default(false);
            $table->text('data');
            $table->string('account_label')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'connector_id']);
        });

        Schema::create('oauth_connector_states', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('connector_id')->constrained()->cascadeOnDelete();
            $table->uuid('connector_credential_id')->nullable();
            $table->string('state_hash')->unique();
            $table->string('name');
            $table->string('scope')->default('team');
            $table->string('redirect_uri');
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('node_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('kind')->default('core');
            $table->string('icon')->nullable();
            $table->string('color')->nullable();
            $table->string('status')->default('operational');
            $table->string('status_note', 300)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('node_category_pins', function (Blueprint $table): void {
            $table->foreignUuid('node_category_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['node_category_id', 'user_id']);
        });

        Schema::create('custom_nodes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('node_categories');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('color')->nullable();
            $table->json('config_schema');
            $table->json('input_schema')->nullable();
            $table->json('output_schema')->nullable();
            $table->string('credential_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'type']);
        });

        Schema::create('secrets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('key');
            $table->string('description')->nullable();
            $table->text('value');
            $table->boolean('is_secret')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('secrets');
        Schema::dropIfExists('custom_nodes');
        Schema::dropIfExists('node_category_pins');
        Schema::dropIfExists('node_categories');
        Schema::dropIfExists('oauth_connector_states');
        Schema::dropIfExists('connector_credentials');
        Schema::dropIfExists('connectors');
    }
};
