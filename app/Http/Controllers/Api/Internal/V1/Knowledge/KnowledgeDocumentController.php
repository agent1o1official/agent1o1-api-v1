<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Knowledge\KnowledgeDocumentRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Read or remove a whole knowledge base document. */
final class KnowledgeDocumentController extends Controller
{
    public function __construct(
        private readonly KnowledgeBase $knowledgeBase,
    ) {}

    /** Read a document back as text. */
    public function show(KnowledgeDocumentRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $source = $request->string('source')->toString();
        $text = $this->knowledgeBase->readDocument($workspace, $source, $request->filled('collection') ? $request->string('collection')->toString() : null, $user, excludeArtifactCollections: true, private: $request->has('private') ? $request->boolean('private') : null, externalId: $request->filled('external_id') ? $request->string('external_id')->toString() : null);

        abort_if($text === null, 404, 'No document found for that source.');

        return ApiResponse::success(['source' => $source, 'text' => $text]);
    }

    /** Remove a document: the member's own when private, else the shared one. */
    public function destroy(KnowledgeDocumentRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        $private = $request->boolean('private');
        Gate::authorize('perform', [$workspace, $private ? Permission::AgentView : Permission::AgentManage]);

        $deleted = $this->knowledgeBase->deleteDocument($workspace, $request->string('source')->toString(), $request->filled('collection') ? $request->string('collection')->toString() : null, $private ? $user->id : null);

        abort_if($deleted === 0, 404, 'No document found for that source.');

        return ApiResponse::success(['deleted_count' => $deleted], 'Document deleted.');
    }
}
