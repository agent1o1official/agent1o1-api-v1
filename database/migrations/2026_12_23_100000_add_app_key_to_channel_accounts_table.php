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
        Schema::table('channel_accounts', function (Blueprint $table): void {
            $table->string('app_key', 64)->default('')->after('external_id');
        });

        // A member's own Slack app is told apart by its bot, so it can share a team with the platform's app.
        DB::table('channel_accounts')->where('kind', 'slack')->orderBy('id')->each(function (object $account): void {
            $settings = json_decode($account->settings ?? '{}', true);

            if (($settings['platform'] ?? false) !== true) {
                DB::table('channel_accounts')->where('id', $account->id)->update(['app_key' => ($settings['bot_user_id'] ?? '') ?: $account->id]);
            }
        });

        Schema::table('channel_accounts', function (Blueprint $table): void {
            $table->dropUnique(['kind', 'external_id']);
            $table->unique(['kind', 'external_id', 'app_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channel_accounts', function (Blueprint $table): void {
            $table->dropUnique(['kind', 'external_id', 'app_key']);
            $table->unique(['kind', 'external_id']);
        });

        Schema::table('channel_accounts', function (Blueprint $table): void {
            $table->dropColumn('app_key');
        });
    }
};
