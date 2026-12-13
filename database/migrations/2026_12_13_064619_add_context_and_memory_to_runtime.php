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
        Schema::table('runtime_messages', function (Blueprint $table): void {
            $table->uuid('compacted_into_id')->nullable()->index();
        });

        Schema::create('runtime_memories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 120);
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->text('value');
            $table->string('type', 32)->default('fact');
            $table->foreignUuid('session_id')->nullable()->constrained('runtime_sessions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['scope', 'user_id', 'key']);
            $table->index(['workspace_id', 'scope']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('runtime_memories');

        Schema::table('runtime_messages', function (Blueprint $table): void {
            $table->dropColumn('compacted_into_id');
        });
    }
};
