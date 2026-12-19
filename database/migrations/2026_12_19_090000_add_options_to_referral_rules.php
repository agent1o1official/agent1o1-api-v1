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
        Schema::table('referral_rules', function (Blueprint $table): void {
            $table->unsignedTinyInteger('amount_percent')->nullable()->after('amount_cents');
            $table->unsignedSmallInteger('hold_days')->nullable()->after('max_per_person');
            $table->string('if_already_on_plan', 16)->default('credits')->after('hold_days');
            $table->unsignedInteger('fallback_credits')->nullable()->after('if_already_on_plan');
            $table->json('conditions')->nullable()->after('fallback_credits');
            $table->timestamp('starts_at')->nullable()->after('conditions');
            $table->timestamp('ends_at')->nullable()->after('starts_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referral_rules', function (Blueprint $table): void {
            $table->dropColumn(['amount_percent', 'hold_days', 'if_already_on_plan', 'fallback_credits', 'conditions', 'starts_at', 'ends_at']);
        });
    }
};
