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
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('trial_reminded_at')->nullable();
            $table->timestamp('end_reminded_at')->nullable();
        });

        Schema::table('plan_grants', function (Blueprint $table): void {
            $table->timestamp('end_reminded_at')->nullable();
        });

        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->boolean('email_digest')->default(false);
        });

        Schema::table('account_notification_preferences', function (Blueprint $table): void {
            $table->boolean('email_digest')->default(false);
        });

        Schema::create('notification_digest_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event_key');
            $table->string('title', 500);
            $table->text('body')->nullable();
            $table->text('action_url')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('notification_digest_items');

        foreach (['account_notification_preferences', 'notification_preferences'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('email_digest');
            });
        }

        Schema::table('plan_grants', function (Blueprint $table): void {
            $table->dropColumn('end_reminded_at');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['trial_reminded_at', 'end_reminded_at']);
        });
    }
};
