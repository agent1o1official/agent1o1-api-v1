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
        Schema::create('data_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });

        Schema::table('workspace_members', function (Blueprint $table): void {
            $table->timestamp('getting_started_dismissed_at')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('workspace_members', function (Blueprint $table): void {
            $table->dropColumn('getting_started_dismissed_at');
        });

        Schema::dropIfExists('data_exports');
    }
};
