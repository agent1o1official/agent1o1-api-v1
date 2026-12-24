<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Run the migrations: claims outlive their workspace, so deleting an account doesn't make its free credits and trial claimable again. */
    public function up(): void
    {
        foreach (['free_credit_claims', 'trial_claims'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropForeign(['workspace_id']);
            });

            Schema::table($name, function (Blueprint $table): void {
                $table->uuid('workspace_id')->nullable()->change();
                $table->foreign('workspace_id')->references('id')->on('workspaces')->nullOnDelete();
            });
        }
    }

    /** Reverse the migrations; claims that lost their workspace can't be kept. */
    public function down(): void
    {
        foreach (['free_credit_claims', 'trial_claims'] as $name) {
            DB::table($name)->whereNull('workspace_id')->delete();

            Schema::table($name, function (Blueprint $table): void {
                $table->dropForeign(['workspace_id']);
            });

            Schema::table($name, function (Blueprint $table): void {
                $table->uuid('workspace_id')->nullable(false)->change();
                $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            });
        }
    }
};
