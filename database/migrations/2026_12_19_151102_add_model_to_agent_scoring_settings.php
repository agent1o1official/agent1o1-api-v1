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
        Schema::table('agent_scoring_settings', function (Blueprint $table): void {
            $table->foreignUuid('model_catalog_id')->nullable()->constrained('model_catalog')->nullOnDelete();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('agent_scoring_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('model_catalog_id');
        });
    }
};
