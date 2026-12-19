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
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('marketing_opted_out_at')->nullable();
        });

        Schema::table('broadcast_campaigns', function (Blueprint $table): void {
            $table->string('channel', 10)->default('both');
            $table->string('notification_summary', 500)->nullable();
            $table->unsignedInteger('skipped_count')->default(0);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('broadcast_campaigns', function (Blueprint $table): void {
            $table->dropColumn(['channel', 'notification_summary', 'skipped_count']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('marketing_opted_out_at');
        });
    }
};
