<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\TryModel;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\TryModelRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Try a model from the model picker with one message. */
final class ModelTrialController extends Controller
{
    /** Send the message and show the answer, its tokens and its credits. */
    public function __invoke(TryModelRequest $request, Workspace $workspace, string $slug, #[CurrentUser] User $user, TryModel $tryModel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);

        $model = ModelCatalog::query()->where('slug', $slug)->where('is_active', true)->where('is_internal', false)->firstOrFail();
        $startedAt = now();
        $outcome = $tryModel->handle($workspace, $user, $model, $request->string('prompt')->toString());

        return ApiResponse::success(['trial' => [
            'text' => $outcome->result->text,
            'duration_ms' => (int) $startedAt->diffInMilliseconds(now()),
            ...$outcome->usage->toArray(),
            'prompt_tokens' => $outcome->usage->uncachedInputTokens(),
            'completion_tokens' => $outcome->usage->visibleOutputTokens(),
            'credits' => $outcome->credits,
            'served_by_own_key' => $outcome->servedByOwnKey,
        ]]);
    }
}
