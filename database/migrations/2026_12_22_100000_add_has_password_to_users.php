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
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('has_password')->default(true);
        });

        // Accounts made through Google or GitHub got a random password, unless one was set since.
        DB::table('users')
            ->whereIn('id', DB::table('auth_events')->select('user_id')->where('event', 'registered')->whereNotNull('context->provider')->whereNotNull('user_id'))
            ->whereNotIn('id', DB::table('auth_events')->select('user_id')->whereIn('event', ['password_reset', 'password_changed'])->whereNotNull('user_id'))
            ->update(['has_password' => false]);
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('has_password');
        });
    }
};
