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
        Schema::create('admin_recommendations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('fingerprint')->unique();
            $table->string('kind', 40);
            $table->string('title', 300);
            $table->text('detail')->nullable();
            $table->json('data')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignUuid('decided_by')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->index(['status', 'kind']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('admin_recommendations');
    }
};
