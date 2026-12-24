<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\StyleRevision;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Style\StyleProfiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Show and change how the member likes Orb's words and finished work, with the earlier versions. */
final class StyleController extends Controller
{
    private const int HISTORY = 20;

    /** Show both kinds. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['styles' => array_map(fn (StyleKind $kind): array => $this->present($workspace, $user, $kind), StyleKind::cases())]);
    }

    /** Save one kind's notes; empty notes clear it. */
    public function update(Request $request, Workspace $workspace, string $kind, #[CurrentUser] User $user, StyleProfiles $profiles): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['notes' => ['present', 'nullable', 'string', 'max:'.StyleProfiles::MAX_CHARS]]);
        $profiles->update($workspace->id, $user->id, StyleKind::from($kind), $request->string('notes')->toString(), StyleSource::Member);

        return ApiResponse::success(['style' => $this->present($workspace, $user, StyleKind::from($kind))], 'Saved.');
    }

    /**
     * Get a kind's notes and its versions, newest first.
     *
     * @return array<string, mixed>
     */
    private function present(Workspace $workspace, User $user, StyleKind $kind): array
    {
        $revisions = StyleRevision::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('kind', $kind)->orderByDesc('version')->limit(self::HISTORY)->get();

        return [
            'kind' => $kind->value,
            'notes' => $revisions->first()->notes ?? '',
            'version' => $revisions->first()->version ?? 0,
            'revisions' => $revisions->map(fn (StyleRevision $revision): array => $revision->only(['id', 'version', 'notes', 'source', 'reason', 'created_at']))->all(),
        ];
    }
}
