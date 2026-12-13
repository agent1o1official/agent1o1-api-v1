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
        Schema::table('agent_threads', function (Blueprint $table): void {
            $table->timestamp('handed_off_at')->nullable();
            $table->foreignUuid('handoff_task_id')->nullable()->index()->constrained('orb_tasks')->nullOnDelete();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('agent_threads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('handoff_task_id');
            $table->dropColumn('handed_off_at');
        });
    }
};
