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
        Schema::create('model_usage_daily', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('date')->index();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('model');
            $table->boolean('own_key')->default(false);
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedInteger('failed_calls')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cache_read_tokens')->default(0);
            $table->unsignedBigInteger('cache_write_tokens')->default(0);
            $table->unsignedBigInteger('reasoning_tokens')->default(0);
            $table->decimal('provider_cost_usd', 14, 6)->default(0);
            $table->timestamps();

            $table->unique(['date', 'workspace_id', 'provider', 'model', 'own_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('model_usage_daily');
    }
};
