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
        Schema::table('orb_rules', function (Blueprint $table): void {
            $table->string('effect', 8)->default('allow')->after('tool');
        });

        Schema::table('orb_settings', function (Blueprint $table): void {
            $table->text('custom_instructions')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orb_settings', function (Blueprint $table): void {
            $table->dropColumn('custom_instructions');
        });

        Schema::table('orb_rules', function (Blueprint $table): void {
            $table->dropColumn('effect');
        });
    }
};
