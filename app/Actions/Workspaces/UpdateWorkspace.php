<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\AuditAction;
use App\Events\Workspaces\WorkspaceTimezoneChanged;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Arr;

/** Change a workspace's settings. */
final readonly class UpdateWorkspace
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Save the given settings.
     *
     * @param  array{name?: string, timezone?: string}  $settings
     */
    public function handle(Workspace $workspace, array $settings): Workspace
    {
        $workspace->update($settings);

        if ($workspace->wasChanged('timezone')) {
            event(new WorkspaceTimezoneChanged($workspace));
        }

        if ($workspace->wasChanged()) {
            $this->recordAuditEvent->handle($workspace, AuditAction::WorkspaceUpdated, $workspace, ['changed' => array_keys(Arr::except($workspace->getChanges(), ['updated_at']))]);
        }

        return $workspace;
    }
}
