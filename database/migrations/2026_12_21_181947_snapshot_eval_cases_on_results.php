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
        Schema::table('agent_eval_cases', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('agent_eval_results', function (Blueprint $table): void {
            $table->string('case_name')->nullable();
            $table->longText('case_input')->nullable();
            $table->json('case_assertions')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agent_eval_results', function (Blueprint $table): void {
            $table->dropColumn(['case_name', 'case_input', 'case_assertions']);
        });

        Schema::table('agent_eval_cases', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
