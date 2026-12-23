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
        Schema::table('ai_call_events', function (Blueprint $table): void {
            $table->index(['ai_provider_credential_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_call_events', function (Blueprint $table): void {
            $table->dropIndex(['ai_provider_credential_id', 'occurred_at']);
        });
    }
};
