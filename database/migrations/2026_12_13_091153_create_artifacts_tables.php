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
        Schema::create('artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->uuid('group_id');
            $table->unsignedInteger('version')->default(1);
            $table->string('title');
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->string('kind', 16);
            $table->string('origin', 16);
            $table->string('access', 16)->default('restricted');
            $table->string('disk');
            $table->string('path');
            $table->nullableUuidMorphs('subject');
            $table->json('sources')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignUuid('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['group_id', 'version']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('artifact_shares', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id')->index();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artifact_shares');
        Schema::dropIfExists('artifacts');
    }
};
