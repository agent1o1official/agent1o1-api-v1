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
            $table->timestamp('dunning_started_at')->nullable();
            $table->unsignedSmallInteger('dunning_attempts')->default(0);
            $table->string('dunning_invoice_id')->nullable();
            $table->timestamp('dunning_next_attempt_at')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['dunning_started_at', 'dunning_attempts', 'dunning_invoice_id', 'dunning_next_attempt_at']);
        });
    }
};
