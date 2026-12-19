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
            $table->string('activation_work', 16)->default('any')->after('network_daily_limit');
            $table->unsignedSmallInteger('activation_min_count')->default(1)->after('activation_work');
            $table->unsignedSmallInteger('activation_window_days')->nullable()->after('activation_min_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referral_programs', function (Blueprint $table): void {
            $table->dropColumn(['activation_work', 'activation_min_count', 'activation_window_days']);
        });
    }
};
