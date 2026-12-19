<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\BillOverage;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Bill the overage credits of every workspace whose period has ended. */
#[Signature('billing:bill-overage')]
#[Description('Invoice overage credits from ended usage periods')]
final class BillOverageCommand extends Command
{
    /** Execute the console command; one workspace failing doesn't stop the rest. */
    public function handle(BillOverage $billOverage): int
    {
        $workspaceIds = UsagePeriod::query()
            ->where('ends_at', '<=', now())
            ->whereColumn('overage_credits_used', '>', 'overage_credits_billed')
            ->distinct()
            ->pluck('workspace_id');

        foreach (Workspace::query()->whereKey($workspaceIds)->get() as $workspace) {
            try {
                $invoice = $billOverage->handle($workspace);
                $this->components->info("{$workspace->name}: ".($invoice instanceof OverageInvoice ? "billed {$invoice->credits} credits" : 'nothing to bill'));
            } catch (Throwable $exception) {
                report($exception);
                $this->components->error("{$workspace->name}: {$exception->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
