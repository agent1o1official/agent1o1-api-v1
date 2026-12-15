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
            $table->json('meta')->nullable();
            $table->timestamp('replaced_at')->nullable();
        });

        Schema::table('agents', function (Blueprint $table): void {
            $table->json('model_source')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('runtime_messages', function (Blueprint $table): void {
            $table->dropColumn(['meta', 'replaced_at']);
        });

        Schema::table('agents', function (Blueprint $table): void {
            $table->dropColumn('model_source');
        });
    }
};
