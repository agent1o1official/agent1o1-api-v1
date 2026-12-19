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
        Schema::create('backups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status', 20);
            $table->string('disk', 50);
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignUuid('triggered_by')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('operations_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 80)->nullable()->unique();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('cadence', 20);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('enabled')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operations_task_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('operations_task_id')->constrained('operations_tasks')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('period', 20);
            $table->text('note')->nullable();
            $table->timestamp('snoozed_until')->nullable();
            $table->foreignUuid('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['operations_task_id', 'period']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('operations_task_entries');
        Schema::dropIfExists('operations_tasks');
        Schema::dropIfExists('backups');
    }
};
