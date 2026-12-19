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
        Schema::table('agent_scoring_settings', function (Blueprint $table): void {
            $table->boolean('sentiment_enabled')->default(true);
            $table->text('sentiment_guidance')->nullable();
        });

        Schema::table('agent_scores', function (Blueprint $table): void {
            $table->string('sentiment', 16)->nullable()->change();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('agent_scores', function (Blueprint $table): void {
            $table->string('sentiment', 16)->nullable(false)->default('neutral')->change();
        });

        Schema::table('agent_scoring_settings', function (Blueprint $table): void {
            $table->dropColumn(['sentiment_enabled', 'sentiment_guidance']);
        });
    }
};
