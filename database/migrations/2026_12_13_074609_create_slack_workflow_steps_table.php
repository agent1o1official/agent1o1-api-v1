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
        Schema::table('workflows', function (Blueprint $table): void {
            $table->boolean('allow_slack_runs')->default(false);
        });

        Schema::create('slack_workflow_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('channel_accounts')->cascadeOnDelete();
            $table->string('function_execution_id')->unique();
            $table->string('callback_id', 64);
            $table->json('inputs')->nullable();
            $table->text('token')->nullable();
            $table->foreignUuid('run_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('status', 16);
            $table->json('outputs')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('slack_workflow_steps');

        Schema::table('workflows', function (Blueprint $table): void {
            $table->dropColumn('allow_slack_runs');
        });
    }
};
