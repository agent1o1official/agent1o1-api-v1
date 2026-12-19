<?php

declare(strict_types=1);

namespace App\Actions\Runs;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Runs\RunShare;

/** Take a run's public link down. */
final readonly class RevokeRunShare
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Revoke it once, keeping a super admin's reason. */
    public function handle(RunShare $share, ?string $reason = null): RunShare
    {
        if ($share->revoked_at !== null) {
            return $share;
        }

        $share->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason])->save();

        $this->audit->handle($share->run->workspace, AuditAction::RunShareRevoked, $share->run, array_filter(['run_share_id' => $share->id, 'reason' => $reason]));

        return $share;
    }
}
