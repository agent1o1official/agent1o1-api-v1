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
        Schema::create('experiments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('hypothesis')->nullable();
            $table->json('variants');
            $table->decimal('guard_threshold', 10, 4)->nullable();
            $table->string('status', 16)->default('draft');
            $table->string('stopped_reason', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('experiment_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('experiment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('variant', 64);
            $table->timestamp('assigned_at');

            $table->unique(['experiment_id', 'workspace_id']);
            $table->index(['experiment_id', 'variant']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('experiment_assignments');
        Schema::dropIfExists('experiments');
    }
};
