<?php

declare(strict_types=1);

namespace App\Console\Commands\Approvals;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalStatus;
use App\Models\Approvals\Approval;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Expire approvals nobody decided in time. */
#[Signature('approvals:expire')]
#[Description('Expire pending approvals that are past their expiry')]
final class ExpireApprovalsCommand extends Command
{
    /** Execute the console command. */
    public function handle(CloseApprovals $closeApprovals): int
    {
        $expired = $closeApprovals->handle(Approval::query()->whereNotNull('expires_at')->where('expires_at', '<=', now()), ApprovalStatus::Expired);

        $this->components->info("{$expired} approvals expired.");

        return self::SUCCESS;
    }
}
