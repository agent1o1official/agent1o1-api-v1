<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A cursor part way through a read holds the provider's page token, which outgrows 255 characters on Google Drive.
     */
    public function up(): void
    {
        Schema::table('knowledge_sources', function (Blueprint $table): void {
            $table->text('sync_cursor')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('knowledge_sources', function (Blueprint $table): void {
            $table->string('sync_cursor')->nullable()->change();
        });
    }
};
