<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Trashing a workflow used to leave its triggers behind, still firing and counting against the plan. Restoring a
     * workflow now makes its published version's triggers again, so the leftovers can go.
     */
    public function up(): void
    {
        DB::table('triggers')
            ->where('target_type', 'workflow')
            ->whereNotExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('workflows')
                ->whereColumn('workflows.id', 'triggers.target_id')
                ->whereNull('workflows.deleted_at'))
            ->delete();
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        //
    }
};
