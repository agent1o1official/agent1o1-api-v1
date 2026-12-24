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
        Schema::create('provider_model_syncs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider')->index();
            $table->string('status');
            $table->string('trigger');
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->unsignedInteger('found_count')->default(0);
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('changed_count')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('price_changed_count')->default(0);
            $table->string('error', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'created_at']);
        });
        Schema::create('provider_models', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider');
            // Exactly what the provider expects: becomes `model_routes.execution_model_id`.
            $table->string('model_id');
            $table->string('canonical_key')->index();
            $table->string('display_name')->nullable();
            $table->string('brand')->nullable()->index();
            $table->string('kind')->index();
            $table->unsignedInteger('context_window')->nullable();
            $table->unsignedInteger('max_output_tokens')->nullable();
            $table->json('input_modalities')->nullable();
            $table->json('output_modalities')->nullable();
            $table->json('capabilities')->nullable();
            // US dollars per million tokens: {input, output, cache_read, cache_write}.
            $table->json('pricing')->nullable();
            $table->boolean('is_free')->default(false);
            // Fields filled from another provider's listing, e.g. {"context_window": "openrouter"}.
            $table->json('enriched_from')->nullable();
            $table->char('fingerprint', 40);
            $table->json('raw')->nullable();
            $table->foreignUuid('model_catalog_id')->nullable()->index()->constrained('model_catalog')->nullOnDelete();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('missing_since')->nullable()->index();
            $table->timestamp('ignored_at')->nullable()->index();
            $table->uuid('ignored_by')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model_id']);
            $table->index(['provider', 'kind']);
        });
        Schema::create('provider_model_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->string('status');
            $table->json('options');
            $table->json('selection');
            $table->string('reason', 500);
            $table->unsignedInteger('total');
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('attached')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            // Per-model outcomes, the last 1,000 kept.
            $table->json('results')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('provider_model_price_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_model_id')->constrained('provider_models')->cascadeOnDelete();
            $table->string('provider');
            $table->string('model_id');
            $table->foreignUuid('model_catalog_id')->nullable()->constrained('model_catalog')->nullOnDelete();
            // US dollars per million tokens: {input, output, cache_read, cache_write}.
            $table->json('old_pricing');
            $table->json('new_pricing');
            // The largest relative change of the input and output price, signed (0.25 is 25% dearer).
            $table->decimal('change_ratio', 12, 6);
            $table->timestamp('detected_at');
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->uuid('acknowledged_by')->nullable();
            $table->timestamps();

            $table->index(['provider_model_id', 'detected_at']);
        });
        Schema::create('provider_model_import_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->json('filter');
            $table->json('options');
            $table->boolean('is_enabled')->default(true);
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedInteger('last_imported')->default(0);
            $table->foreignUuid('last_import_id')->nullable()->constrained('provider_model_imports')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('provider_model_saved_filters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->json('filters');
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('provider_model_saved_filters');
        Schema::dropIfExists('provider_model_import_rules');
        Schema::dropIfExists('provider_model_price_changes');
        Schema::dropIfExists('provider_model_imports');
        Schema::dropIfExists('provider_models');
        Schema::dropIfExists('provider_model_syncs');
    }
};
