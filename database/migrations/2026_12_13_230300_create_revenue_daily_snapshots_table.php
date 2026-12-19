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
        Schema::create('revenue_daily_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('date')->unique();
            $table->string('currency', 3);
            $table->unsignedBigInteger('mrr_cents');
            $table->unsignedInteger('paying_subscriptions');
            $table->unsignedInteger('trialing_subscriptions');
            $table->unsignedBigInteger('new_mrr_cents');
            $table->unsignedBigInteger('churned_mrr_cents');
            $table->unsignedBigInteger('one_time_cents');
            $table->timestamps();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('revenue_daily_snapshots');
    }
};
