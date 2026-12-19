<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['connectors', 'node_categories', 'templates', 'model_catalog'];

    /** Run the migrations: remember which fields an admin changed by hand, so the setup sync leaves them alone. */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->json('admin_edited_fields')->nullable();
            });
        }
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('admin_edited_fields');
            });
        }
    }
};
