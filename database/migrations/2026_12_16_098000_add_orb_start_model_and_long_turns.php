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
        Schema::table('orb_settings', function (Blueprint $table): void {
            $table->foreignUuid('model_catalog_id')->nullable()->constrained('model_catalog')->nullOnDelete();
            $table->string('effort', 8)->nullable();
            $table->timestamp('proactive_started_at')->nullable();
        });

        Schema::table('runtime_turns', function (Blueprint $table): void {
            $table->unsignedSmallInteger('continuations')->default(0);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('orb_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('model_catalog_id');
            $table->dropColumn(['effort', 'proactive_started_at']);
        });

        Schema::table('runtime_turns', function (Blueprint $table): void {
            $table->dropColumn('continuations');
        });
    }
};
