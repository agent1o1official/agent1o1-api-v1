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
        Schema::create('page_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignUuid('page_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->nullable()->index()->constrained('runs')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('visitor_hash', 64)->nullable();
            $table->string('secret_hash', 64);
            $table->boolean('is_test')->default(false);
            $table->char('variant', 1)->default('a');
            $table->json('input')->nullable();
            $table->timestamps();

            $table->index(['page_id', 'created_at']);
        });

        Schema::create('page_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('page_id')->constrained()->cascadeOnDelete();
            $table->char('variant', 1)->default('a');
            $table->string('type', 16);
            $table->string('visitor_hash', 64);
            $table->date('day');
            $table->timestamp('created_at')->nullable();

            $table->unique(['page_id', 'type', 'variant', 'visitor_hash', 'day'], 'page_events_unique_visit');
            $table->index(['page_id', 'day']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('page_events');
        Schema::dropIfExists('page_submissions');
    }
};
