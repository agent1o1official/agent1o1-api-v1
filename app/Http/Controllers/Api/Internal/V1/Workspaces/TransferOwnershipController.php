<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\TransferOwnership;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\TransferOwnershipRequest;
use App\Http\Resources\Workspaces\WorkspaceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Let owners hand their workspace to another member. */
final class TransferOwnershipController extends Controller
{
    /** Transfer the workspace, answering with it as its previous owner now sees it. */
    public function store(TransferOwnershipRequest $request, Workspace $workspace, #[CurrentUser] User $user, TransferOwnership $transferOwnership): JsonResponse
    {
        return ApiResponse::success(
            ['workspace' => WorkspaceResource::make($transferOwnership->handle($workspace, $user, $request->string('user_id')->toString()))],
            'Ownership transferred.',
        );
    }
}
