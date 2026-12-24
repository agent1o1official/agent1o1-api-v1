<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Run the migrations: a null field means the member never chose it. */
    public function up(): void
    {
        foreach (['notification_preferences', 'account_notification_preferences'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('in_app')->nullable()->change();
                $table->boolean('email')->nullable()->change();
                $table->boolean('email_digest')->nullable()->change();
            });
        }
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        foreach (['notification_preferences', 'account_notification_preferences'] as $name) {
            DB::table($name)->whereNull('in_app')->update(['in_app' => true]);
            DB::table($name)->whereNull('email')->update(['email' => false]);
            DB::table($name)->whereNull('email_digest')->update(['email_digest' => false]);

            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('in_app')->default(true)->change();
                $table->boolean('email')->default(false)->change();
                $table->boolean('email_digest')->default(false)->change();
            });
        }
    }
};
