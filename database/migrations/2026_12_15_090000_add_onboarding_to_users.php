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
        Schema::table('users', function (Blueprint $table): void {
            $table->string('job_role', 32)->nullable();
            $table->string('discovery_source', 32)->nullable();
            $table->string('onboarding_current_step', 32)->nullable();
            $table->json('onboarding_skipped_steps')->nullable();
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->timestamp('onboarding_dismissed_at')->nullable();
            $table->timestamp('onboarding_reminder_sent_at')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['job_role', 'discovery_source', 'onboarding_current_step', 'onboarding_skipped_steps', 'onboarding_completed_at', 'onboarding_dismissed_at', 'onboarding_reminder_sent_at']);
        });
    }
};
