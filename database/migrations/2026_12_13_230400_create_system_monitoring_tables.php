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
        Schema::create('scheduled_command_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('command');
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->integer('exit_code')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 500)->nullable();

            $table->index(['command', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('system_health_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status', 16);
            $table->json('checks');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('system_health_snapshots');
        Schema::dropIfExists('scheduled_command_runs');
    }
};
