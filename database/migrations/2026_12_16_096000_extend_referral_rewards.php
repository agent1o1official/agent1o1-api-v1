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
        Schema::create('referral_blocked_domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('domain')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::table('referral_rules', function (Blueprint $table): void {
            $table->unsignedInteger('amount_cents')->nullable();
        });

        Schema::table('referral_rewards', function (Blueprint $table): void {
            $table->unsignedInteger('amount_cents')->nullable();
            $table->string('balance_transaction_id')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('referral_rewards', function (Blueprint $table): void {
            $table->dropColumn(['amount_cents', 'balance_transaction_id']);
        });

        Schema::table('referral_rules', function (Blueprint $table): void {
            $table->dropColumn('amount_cents');
        });

        Schema::dropIfExists('referral_blocked_domains');
    }
};
