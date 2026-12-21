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
        Schema::create('payment_reversals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('gateway', 32);
            $table->string('payment_reference');
            $table->string('customer_id')->nullable();
            $table->string('reason');
            $table->boolean('partial')->default(false);
            $table->timestamps();

            $table->unique(['gateway', 'payment_reference']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_reversals');
    }
};
