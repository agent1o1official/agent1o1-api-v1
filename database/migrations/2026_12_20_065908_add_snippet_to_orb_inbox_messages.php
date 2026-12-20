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
        Schema::table('orb_inbox_messages', function (Blueprint $table): void {
            $table->string('snippet', 300)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orb_inbox_messages', function (Blueprint $table): void {
            $table->dropColumn('snippet');
        });
    }
};
