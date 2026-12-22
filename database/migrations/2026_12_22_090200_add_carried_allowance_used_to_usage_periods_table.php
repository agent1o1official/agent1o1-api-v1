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
        Schema::table('usage_periods', function (Blueprint $table): void {
            $table->unsignedInteger('carried_allowance_used')->default(0)->after('credits_limit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('usage_periods', function (Blueprint $table): void {
            $table->dropColumn('carried_allowance_used');
        });
    }
};
