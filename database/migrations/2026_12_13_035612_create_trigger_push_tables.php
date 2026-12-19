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
        Schema::create('provider_watches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('credential_id')->nullable()->index()->constrained('connector_credentials')->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('resource_key');
            $table->string('external_id')->nullable();
            $table->text('secret')->nullable();
            $table->json('meta')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('renew_at')->nullable();
            $table->timestamp('release_at')->nullable();
            $table->timestamp('last_ok_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'credential_id', 'resource_key']);
            $table->index(['status', 'renew_at']);
            $table->index('release_at');
        });

        Schema::create('trigger_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('trigger_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('watch_id')->nullable()->index()->constrained('provider_watches')->nullOnDelete();
            $table->string('provider', 64);
            $table->string('mechanism', 16)->default('push');
            $table->string('routing_key');
            $table->string('status', 20)->default('pending');
            $table->string('external_id')->nullable();
            $table->json('cursor')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('last_ok_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['provider', 'routing_key', 'status']);
        });

        Schema::create('provider_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 64);
            $table->string('event_id');
            $table->string('event_type');
            $table->string('routing_key')->nullable();
            $table->json('payload');
            $table->string('status', 16)->default('received');
            $table->text('error')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
            $table->index(['provider', 'routing_key']);
            $table->index('received_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provider_events');
        Schema::dropIfExists('trigger_subscriptions');
        Schema::dropIfExists('provider_watches');
    }
};
