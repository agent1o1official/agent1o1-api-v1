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
            $table->foreignUuid('launch_changelog_entry_id')->nullable()->constrained('changelog_entries')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channel_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('launch_changelog_entry_id');
        });
    }
};
