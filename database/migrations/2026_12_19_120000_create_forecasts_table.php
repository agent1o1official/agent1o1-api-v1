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
        Schema::create('forecasts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 32);
            $table->date('made_on');
            $table->date('target_date');
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('actual')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'made_on', 'target_date']);
            $table->index(['kind', 'target_date']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('forecasts');
    }
};
