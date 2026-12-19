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
        Schema::table('approvals', function (Blueprint $table): void {
            $table->boolean('remember_decision')->default(false)->after('edited_arguments');
            $table->boolean('stop_requested')->default(false)->after('remember_decision');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('approvals', function (Blueprint $table): void {
            $table->dropColumn(['remember_decision', 'stop_requested']);
        });
    }
};
