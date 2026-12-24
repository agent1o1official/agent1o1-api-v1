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
        Schema::create('agent_place_choices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('place');
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('chosen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['channel_account_id', 'place']);
        });

        Schema::table('channel_settings', function (Blueprint $table): void {
            $table->boolean('auto_pause')->default(false);
            $table->boolean('paused_by_system')->default(false);
            $table->string('scheduled_status', 20)->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->foreignUuid('scheduled_by')->nullable()->constrained('super_admins')->nullOnDelete();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('channel_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scheduled_by');
            $table->dropColumn(['auto_pause', 'paused_by_system', 'scheduled_status', 'scheduled_for']);
        });

        Schema::dropIfExists('agent_place_choices');
    }
};
