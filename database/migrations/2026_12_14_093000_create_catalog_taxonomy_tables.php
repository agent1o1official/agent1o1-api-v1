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
        Schema::create('catalog_functions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_vendors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_node_overrides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('node_type')->unique();
            $table->string('status', 20);
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });

        Schema::table('node_categories', function (Blueprint $table): void {
            $table->json('functions')->nullable();
            $table->string('vendor')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::table('node_categories', function (Blueprint $table): void {
            $table->dropColumn(['functions', 'vendor']);
        });

        Schema::dropIfExists('catalog_node_overrides');
        Schema::dropIfExists('catalog_vendors');
        Schema::dropIfExists('catalog_functions');
    }
};
