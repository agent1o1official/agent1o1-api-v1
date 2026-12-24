<?php

declare(strict_types=1);

namespace App\Notifications\Runs;

use App\Enums\Notifications\NotificationType;
use App\Models\Runs\Run;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;
use Override;

/** Tell owners, admins and whoever started it that a run failed, once per run. */
final class RunFailed extends AppNotification
{
    private readonly string $runId;

    public function __construct(Run $run, string $title, string $targetId, ?string $error)
    {
        $this->runId = $run->id;

        parent::__construct(
            type: NotificationType::RunFailed,
            title: $title,
            body: $error === null || $error === '' ? 'No error details were recorded.' : Str::limit($error, 300),
            data: ['run_id' => $run->id, 'target_id' => $targetId],
            workspaceId: $run->workspace_id,
        );
    }

    /** Get a key that makes the notification send once per person. */
    #[Override]
    public function idempotencyKey(): string
    {
        return "run-failed:{$this->runId}";
    }
}
