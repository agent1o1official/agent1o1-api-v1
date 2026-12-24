<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('processed_webhook_events', function (Blueprint $table): void {
            $table->timestamp('completed_at')->nullable()->after('processed_at');
        });

        // Events claimed before this column existed were handled, and must not be handled again.
        DB::table('processed_webhook_events')->update(['completed_at' => DB::raw('processed_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('processed_webhook_events', function (Blueprint $table): void {
            $table->dropColumn('completed_at');
        });
    }
};
