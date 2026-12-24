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
        Schema::table('announcements', function (Blueprint $table): void {
            $table->boolean('blocks_writes')->default(false);
            $table->string('read_only_message', 300)->nullable();
        });

        Schema::table('changelog_entries', function (Blueprint $table): void {
            $table->json('areas')->nullable();
            $table->json('audience')->nullable();
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('broadcast_campaigns', function (Blueprint $table): void {
            $table->timestamp('recalled_at')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('broadcast_campaigns', function (Blueprint $table): void {
            $table->dropColumn('recalled_at');
        });

        Schema::table('changelog_entries', function (Blueprint $table): void {
            $table->dropColumn(['areas', 'audience', 'archived_at']);
        });

        Schema::table('announcements', function (Blueprint $table): void {
            $table->dropColumn(['blocks_writes', 'read_only_message']);
        });
    }
};
