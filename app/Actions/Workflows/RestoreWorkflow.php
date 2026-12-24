<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Actions\Triggers\UpdateTrigger;
use App\Enums\Billing\PlanLimit;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Services\Billing\PlanLimits;
use Illuminate\Support\Facades\DB;

/**
 * Bring a workflow back from the trash, within the plan, switching on the triggers that trashing it switched off.
 */
final readonly class RestoreWorkflow
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PlanLimits $limits, private UpdateTrigger $updateTrigger) {}

    /**
     * Restore it.
     *
     * A trigger the plan has no room for any more stays paused instead of undoing the restore.
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Workflow $workflow): Workflow
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Workflows);

        DB::transaction(function () use ($workflow): void {
            $workflow->restore();

            Trigger::query()->with('workspace')->where('target_type', 'workflow')->where('target_id', $workflow->id)->where('disabled_reason', TriggerDisabledReason::Trashed)->oldest()->oldest('id')->get()
                ->each($this->switchOn(...));
        });

        return $workflow;
    }

    /**
     * Switch a trigger back on, or leave it paused when the plan's active triggers are used up.
     */
    private function switchOn(Trigger $trigger): void
    {
        try {
            $this->updateTrigger->handle($trigger, ['is_active' => true]);
        } catch (PlanLimitExceeded) {
            $trigger->forceFill(['disabled_reason' => null])->save();
        }
    }
}
