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
        Schema::create('billing_webhook_failures', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('gateway', 32);
            $table->string('event_id');
            $table->string('type')->nullable();
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('first_failed_at');
            $table->timestamp('last_failed_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'event_id']);
            $table->index('resolved_at');
        });

        Schema::table('alert_events', function (Blueprint $table): void {
            $table->timestamp('escalated_at')->nullable()->after('last_notified_at');
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->dropColumn('escalated_at');
        });

        Schema::dropIfExists('billing_webhook_failures');
    }
};
