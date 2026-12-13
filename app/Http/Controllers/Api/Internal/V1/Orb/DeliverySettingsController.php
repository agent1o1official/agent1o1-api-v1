<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\UpdateDeliveryRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Delivery\DeliveryRoutes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Choose which messaging service gets Orb's decisions and task updates. */
final class DeliverySettingsController extends Controller
{
    /** Show the chosen routes and the member's conversations to choose from. */
    public function show(Workspace $workspace, #[CurrentUser] User $user, DeliveryRoutes $routes): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success($this->state($workspace, $user, $routes));
    }

    /** Save the routes; each must be one of the member's own conversations. */
    public function update(UpdateDeliveryRequest $request, Workspace $workspace, #[CurrentUser] User $user, DeliveryRoutes $routes): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $chosen = $request->routes();
        $own = $routes->conversations($workspace->id, $user->id)->whereKey(array_filter($chosen))->pluck('id')->all();

        foreach ($chosen as $kind => $conversationId) {
            abort_if($conversationId !== null && ! in_array($conversationId, $own, true), 422, "The {$kind} route must be one of your own conversations.");
        }

        $routes->save($workspace, $user, $chosen);

        return ApiResponse::success($this->state($workspace, $user, $routes), 'Saved.');
    }

    /**
     * Get the routes and the choices.
     *
     * @return array{routes: array<string, ?string>, conversations: array<int, array<string, mixed>>}
     */
    private function state(Workspace $workspace, User $user, DeliveryRoutes $routes): array
    {
        return [
            'routes' => $routes->chosen($workspace, $user),
            'conversations' => $routes->choices($workspace, $user)->map(fn (ChannelConversation $conversation): array => [
                'id' => $conversation->id,
                'kind' => $conversation->account->kind->value,
                'account' => $conversation->account->name,
                'last_inbound_at' => $conversation->last_inbound_at,
            ])->values()->all(),
        ];
    }
}
