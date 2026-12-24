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
        Schema::create('plan_price_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('interval', 20);
            $table->string('price_id');
            $table->unsignedInteger('amount_cents');
            $table->timestamp('retired_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['gateway', 'price_id']);
            $table->index(['plan_id', 'interval']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('plan_price_history');
    }
};
