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
        Schema::create('orb_style_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedInteger('version');
            $table->text('notes');
            $table->string('source', 16);
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id', 'kind', 'version']);
        });

        Schema::create('orb_message_feedback', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('message_id')->unique()->constrained('orb_messages')->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('rating', 8);
            $table->text('comment')->nullable();
            $table->string('status', 16);
            $table->json('applied_change')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('orb_message_feedback');
        Schema::dropIfExists('orb_style_revisions');
    }
};
