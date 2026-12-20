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
        Schema::table('channel_settings', function (Blueprint $table): void {
            $table->json('allowed_plan_ids')->nullable();
            $table->string('tagline', 160)->nullable();
            $table->json('planned')->nullable();
            $table->string('badge', 20)->nullable();
            $table->timestamp('badge_until')->nullable();
            $table->unsignedSmallInteger('sort_order')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channel_settings', function (Blueprint $table): void {
            $table->dropColumn(['allowed_plan_ids', 'tagline', 'planned', 'badge', 'badge_until', 'sort_order']);
        });
    }
};
