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
        Schema::table('agent_reflection_settings', function (Blueprint $table): void {
            $table->boolean('auto_apply')->default(false)->after('extra_instructions');
            $table->boolean('notify_on_skip')->default(false)->after('auto_apply');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agent_reflection_settings', function (Blueprint $table): void {
            $table->dropColumn(['auto_apply', 'notify_on_skip']);
        });
    }
};
