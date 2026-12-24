<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\CreateRule;
use App\Enums\Orb\RuleEffect;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\StoreRuleRequest;
use App\Http\Requests\Orb\UpdateRuleRequest;
use App\Http\Resources\Orb\RuleResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The member's rules for what Orb may do without asking. */
final class RuleController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $rules = Rule::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->oldest()->get();

        return ApiResponse::success(['rules' => RuleResource::collection($rules)]);
    }

    /** Add one; rules never cover payments, purchases, deletions or creating accounts. */
    public function store(StoreRuleRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateRule $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        /** @var list<string> $recipients */
        $recipients = $request->safe()->array('recipients');

        $rule = $create->handle(
            $user,
            $workspace,
            $request->string('tool')->toString(),
            $request->string('description')->toString(),
            $request->filled('destination') ? $request->string('destination')->toString() : null,
            $recipients,
            $request->enum('effect', RuleEffect::class) ?? RuleEffect::Allow,
            $request->toolEffect(),
        );

        return ApiResponse::created(['rule' => RuleResource::make($rule)], 'Rule saved.');
    }

    /** Change one or switch it off. */
    public function update(UpdateRuleRequest $request, Workspace $workspace, Rule $rule, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeRule($workspace, $rule, $user);

        /** @var array<string, mixed> $changes */
        $changes = $request->safe()->only(['description', 'destination', 'recipients', 'enabled']);
        $rule->update($changes);

        return ApiResponse::success(['rule' => RuleResource::make($rule)], 'Saved.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, Rule $rule, #[CurrentUser] User $user): Response
    {
        $this->authorizeRule($workspace, $rule, $user);

        $rule->delete();

        return ApiResponse::noContent();
    }

    /** Check the rule is the member's own in this workspace. */
    private function authorizeRule(Workspace $workspace, Rule $rule, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($rule->workspace_id !== $workspace->id || $rule->user_id !== $user->id, 404);
    }
}
