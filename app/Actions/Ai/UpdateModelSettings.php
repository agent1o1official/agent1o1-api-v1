<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Workspaces\Workspace;

/** Change a workspace's default model and which models it allows. */
final readonly class UpdateModelSettings
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * Save the settings given.
     *
     * @param  array<string, mixed>  $settings
     */
    public function handle(Workspace $workspace, array $settings): WorkspaceModelSettings
    {
        $saved = WorkspaceModelSettings::query()->updateOrCreate(['workspace_id' => $workspace->id], $settings);

        $this->audit->handle($workspace, AuditAction::ModelSettingsUpdated, null, ['default_model_catalog_id' => $saved->default_model_catalog_id, 'allowed_model_catalog_ids' => $saved->allowed_model_catalog_ids]);

        return $saved;
    }
}
