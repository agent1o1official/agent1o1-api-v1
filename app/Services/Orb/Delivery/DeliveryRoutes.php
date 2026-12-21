<?php

declare(strict_types=1);

namespace App\Services\Orb\Delivery;

use App\Enums\Orb\MessageKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Orb\Message;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where Orb's messages go outside the apps: decisions and task updates to the conversation the member chose for that kind, else, like every reply, back where they last wrote from.
 */
final readonly class DeliveryRoutes
{
    /** The kinds a member can send somewhere of their own choosing. */
    public const array ROUTABLE = [MessageKind::Decision, MessageKind::TaskUpdate];

    /** Get the conversation an Orb message goes to, if any. */
    public function for(Message $message): ?ChannelConversation
    {
        $thread = $message->thread;

        if (in_array($message->kind, self::ROUTABLE, true)) {
            $routes = OrbSettings::query()->where('workspace_id', $thread->workspace_id)->where('user_id', $thread->user_id)->value('delivery_routes');
            $chosen = is_array($routes) ? ($routes[$message->kind->value] ?? null) : null;

            if (is_string($chosen) && ($conversation = $this->conversations($thread->workspace_id, $thread->user_id)->find($chosen)) instanceof ChannelConversation) {
                return $conversation;
            }
        }

        return $thread->reply_to_conversation_id === null ? null : $this->conversations($thread->workspace_id, $thread->user_id)->find($thread->reply_to_conversation_id);
    }

    /**
     * Get the conversations a member may choose: their own, with a sender linked to them.
     *
     * @return Builder<ChannelConversation>
     */
    public function conversations(string $workspaceId, string $userId): Builder
    {
        return ChannelConversation::query()
            ->where('workspace_id', $workspaceId)
            ->whereHas('identity', fn (Builder $identities): Builder => $identities->where('user_id', $userId));
    }

    /**
     * Get a member's chosen routes.
     *
     * @return array<string, ?string>
     */
    public function chosen(Workspace $workspace, User $user): array
    {
        $routes = OrbSettings::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->value('delivery_routes');
        $chosen = [];

        foreach (self::ROUTABLE as $kind) {
            $value = is_array($routes) ? ($routes[$kind->value] ?? null) : null;
            $chosen[$kind->value] = is_string($value) ? $value : null;
        }

        return $chosen;
    }

    /**
     * Save a member's routes; a null kind goes back to wherever they last wrote from.
     *
     * @param  array<string, ?string>  $routes
     */
    public function save(Workspace $workspace, User $user, array $routes): void
    {
        OrbSettings::query()->updateOrCreate(
            ['workspace_id' => $workspace->id, 'user_id' => $user->id],
            ['delivery_routes' => array_filter($routes, is_string(...)) ?: null],
        );
    }

    /**
     * List the conversations a member may choose, newest first.
     *
     * @return Collection<int, ChannelConversation>
     */
    public function choices(Workspace $workspace, User $user): Collection
    {
        return $this->conversations($workspace->id, $user->id)->with('account')->latest('last_inbound_at')->get();
    }
}
