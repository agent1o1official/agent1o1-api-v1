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
        Schema::table('referral_programs', function (Blueprint $table): void {
            $table->boolean('block_disposable_email')->default(true);
            $table->boolean('block_shared_workspace')->default(true);
            $table->boolean('block_shared_card')->default(true);
            $table->unsignedSmallInteger('network_window_hours')->default(24);
            $table->unsignedInteger('velocity_alert_per_hour')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('referral_programs', function (Blueprint $table): void {
            $table->dropColumn(['block_disposable_email', 'block_shared_workspace', 'block_shared_card', 'network_window_hours', 'velocity_alert_per_hour']);
        });
    }
};
