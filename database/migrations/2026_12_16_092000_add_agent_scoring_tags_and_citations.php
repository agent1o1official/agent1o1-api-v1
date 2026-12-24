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
        Schema::table('runtime_messages', function (Blueprint $table): void {
            $table->json('citations')->nullable();
        });

        Schema::create('agent_tag', function (Blueprint $table): void {
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tag_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['agent_id', 'tag_id']);
        });

        Schema::create('agent_scoring_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->json('criteria')->nullable();
            $table->json('tags')->nullable();
            $table->json('data_points')->nullable();
            $table->boolean('sentiment_affects_grade')->default(false);
            $table->timestamps();
        });

        Schema::create('agent_scores', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->unique()->constrained('agent_threads')->cascadeOnDelete();
            $table->string('grade', 20);
            $table->string('outcome', 16);
            $table->string('sentiment', 16);
            $table->text('summary')->nullable();
            $table->json('criteria')->nullable();
            $table->json('tags')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('scored_at');
            $table->timestamps();

            $table->index(['agent_id', 'grade', 'scored_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('agent_scores');
        Schema::dropIfExists('agent_scoring_settings');
        Schema::dropIfExists('agent_tag');

        Schema::table('runtime_messages', function (Blueprint $table): void {
            $table->dropColumn('citations');
        });
    }
};
