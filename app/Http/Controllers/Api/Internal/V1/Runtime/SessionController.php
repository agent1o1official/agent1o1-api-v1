<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Resources\Runtime\SessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show a runtime session with its latest messages and recent turns, as its host allows. */
final class SessionController extends Controller
{
    private const int MESSAGES = 200;

    /** Show it, or with before the messages older than that one. */
    public function show(Request $request, Workspace $workspace, Session $session, #[CurrentUser] User $user, SessionHosts $hosts): JsonResponse
    {
        abort_if($session->workspace_id !== $workspace->id || ! $hosts->for($session)->canAccess($user, $session), 404);

        $request->validate(['before' => ['nullable', 'uuid']]);
        $before = $request->filled('before') ? $session->messages()->findOrFail($request->string('before')->toString()) : null;
        $messages = $session->messages()->current()
            ->when($before !== null, fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->where('created_at', '<', $before?->created_at)->orWhere(fn (Builder $query): Builder => $query->where('created_at', $before?->created_at)->where('id', '<', $before?->id))))
            ->latest()->latest('id')->limit(self::MESSAGES + 1)->get();
        $hasEarlier = $messages->count() > self::MESSAGES;
        $session->setRelation('messages', $messages->take(self::MESSAGES)->reverse()->values());

        return ApiResponse::success(['has_earlier_messages' => $hasEarlier, 'session' => SessionResource::make($session->load([
            'turns' => fn (HasMany $query): HasMany => $query->latest()->latest('id')->limit(20),
        ]))]);
    }
}
