<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Ai\ModelSourceChoice;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Routing\SourceId;

/** Clear a workspace's chosen source for a model, so it goes back to Automatic. */
final readonly class ResetModelSource
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Clear it, if there is one. */
    public function handle(Workspace $workspace, string $modelCatalogId): ModelSourceChoice
    {
        $existing = WorkspaceModelPreference::query()->where('workspace_id', $workspace->id)->where('model_catalog_id', $modelCatalogId)->first();

        if ($existing !== null) {
            $existing->delete();
            $this->audit->handle($workspace, AuditAction::ModelSourceChanged, null, ['model_catalog_id' => $modelCatalogId, 'source' => SourceId::AUTOMATIC, 'strict' => false]);
        }

        return new ModelSourceChoice($modelCatalogId, SourceId::AUTOMATIC);
    }
}
