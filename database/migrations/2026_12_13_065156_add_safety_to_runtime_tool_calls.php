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
        Schema::table('runtime_tool_calls', function (Blueprint $table): void {
            $table->string('effect', 16)->nullable();
            $table->foreignUuid('approval_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('runtime_tool_calls', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approval_id');
            $table->dropColumn('effect');
        });
    }
};
