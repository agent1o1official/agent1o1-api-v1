<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Run the migrations. */
    public function up(): void
    {
        Schema::table('orb_inbox_messages', function (Blueprint $table): void {
            $table->unsignedTinyInteger('attempts')->default(0);
        });

        // Mail that failed before retries existed stays as it is, rather than being answered late.
        DB::table('orb_inbox_messages')->where('status', 'failed')->update(['attempts' => 3]);
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('orb_inbox_messages', function (Blueprint $table): void {
            $table->dropColumn('attempts');
        });
    }
};
