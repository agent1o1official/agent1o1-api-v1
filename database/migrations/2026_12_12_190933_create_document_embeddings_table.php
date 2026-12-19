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
        Schema::create('document_embeddings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('collection')->default('default');
            $table->uuid('knowledge_source_id')->nullable();
            $table->string('external_id')->nullable();
            $table->string('source')->nullable();
            $table->unsignedInteger('chunk_index')->default(0);
            $table->longText('chunk_text');
            $table->json('embedding');
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('ingest_revision')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'collection']);
            $table->index(['workspace_id', 'owner_id']);
            $table->index(['workspace_id', 'source']);
            $table->index(['knowledge_source_id', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_embeddings');
    }
};
