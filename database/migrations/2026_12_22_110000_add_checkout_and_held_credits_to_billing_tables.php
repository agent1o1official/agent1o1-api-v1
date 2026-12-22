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
        Schema::table('billing_customers', function (Blueprint $table): void {
            $table->string('subscription_checkout_id')->nullable()->after('gateway_customer_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreignUuid('credits_plan_id')->nullable()->after('plan_id')->constrained('plans')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_customers', function (Blueprint $table): void {
            $table->dropColumn('subscription_checkout_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('credits_plan_id');
        });
    }
};
