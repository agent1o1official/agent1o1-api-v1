<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Actions\Knowledge\SyncKnowledgeSource;
use App\Http\Controllers\Api\Internal\V1\Knowledge\Concerns\AuthorizesKnowledgeSources;
use App\Http\Controllers\Controller;
use App\Http\Resources\Knowledge\KnowledgeSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Sync a knowledge source now. */
final class KnowledgeSourceSyncController extends Controller
{
    use AuthorizesKnowledgeSources;

    /** Queue the sync. */
    public function store(Workspace $workspace, KnowledgeSource $knowledgeSource, #[CurrentUser] User $user, SyncKnowledgeSource $sync): JsonResponse
    {
        $this->authorizeChange($workspace, $knowledgeSource, $user);

        $sync->handle($knowledgeSource);

        return ApiResponse::success(['source' => KnowledgeSourceResource::make($knowledgeSource->refresh())], 'Syncing.');
    }
}
