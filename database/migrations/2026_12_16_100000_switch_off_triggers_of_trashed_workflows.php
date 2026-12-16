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
     * Trashing a workflow used to leave its triggers on, counting against the plan. They are switched off the way trashing
     * does it now, so restoring the workflow switches them back on; triggers of workflows deleted for good are removed.
     */
    public function up(): void
    {
        DB::table('triggers')
            ->where('target_type', 'workflow')
            ->whereNotExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('workflows')->whereColumn('workflows.id', 'triggers.target_id'))
            ->delete();

        DB::table('triggers')
            ->where('target_type', 'workflow')
            ->where('is_active', true)
            ->whereExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('workflows')
                ->whereColumn('workflows.id', 'triggers.target_id')
                ->whereNotNull('workflows.deleted_at'))
            ->update(['is_active' => false, 'disabled_reason' => 'trashed']);
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        //
    }
};
