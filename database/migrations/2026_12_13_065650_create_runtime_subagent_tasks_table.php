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
        Schema::table('runtime_sessions', function (Blueprint $table): void {
            $table->foreignUuid('parent_session_id')->nullable()->index()->constrained('runtime_sessions')->cascadeOnDelete();
        });

        Schema::create('runtime_subagent_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('parent_session_id')->constrained('runtime_sessions')->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('runtime_sessions')->cascadeOnDelete();
            $table->string('target');
            $table->text('task');
            $table->string('status', 24);
            $table->longText('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['parent_session_id', 'collected_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('runtime_subagent_tasks');

        Schema::table('runtime_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_session_id');
        });
    }
};
