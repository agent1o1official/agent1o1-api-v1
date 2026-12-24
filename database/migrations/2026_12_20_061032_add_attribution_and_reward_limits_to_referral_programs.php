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
        Schema::table('referral_programs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attribution_window_days')->nullable()->default(30);
            $table->json('referrer_plan_ids')->nullable();
            $table->unsignedSmallInteger('max_stacked_plan_days')->nullable();
            $table->boolean('revoke_on_partial_refund')->default(false);
            $table->boolean('require_verified_email')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referral_programs', function (Blueprint $table): void {
            $table->dropColumn(['attribution_window_days', 'referrer_plan_ids', 'max_stacked_plan_days', 'revoke_on_partial_refund', 'require_verified_email']);
        });
    }
};
