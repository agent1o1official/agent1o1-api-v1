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
        foreach (['templates', 'template_collections'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('hidden_at')->nullable();
            });
        }
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        foreach (['templates', 'template_collections'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('hidden_at');
            });
        }
    }
};
