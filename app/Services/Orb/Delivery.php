<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Data\Channels\PushMessage;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Events\Orb\MessageCreated;
use App\Events\Orb\MessageUpdated;
use App\Models\Channels\ChannelConversation;
use App\Models\Orb\Message;
use App\Models\Runtime\Turn;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\ChannelOutbox;
use App\Services\Channels\Push\PushSender;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Delivery\ChannelCards;
use App\Services\Orb\Delivery\DeliveryRoutes;
use App\Services\Runtime\TurnFiles;
use Illuminate\Support\Str;

/**
 * Everything Orb sends a member goes out here: live to their apps; for Orb's own messages also to a messaging service, the one chosen for that kind or the one they last wrote from; and decisions and task updates as push notifications.
 */
final readonly class Delivery
{
    private const int PUSH_BODY_CHARS = 180;

    public function __construct(
        private ChannelOutbox $outbox,
        private DeliveryRoutes $routes,
        private ChannelCards $cards,
        private PushSender $push,
        private ChannelManager $channels,
        private TurnFiles $files,
    ) {}

    /** Show a changed message, such as a decided card, in the member's apps. */
    public function update(Message $message): void
    {
        rescue(fn () => event(new MessageUpdated($message)));
    }

    /** Deliver a message. */
    public function send(Message $message): void
    {
        // The broadcast is sent at once, and an unreachable socket server must not stop the message being handled.
        rescue(fn () => event(new MessageCreated($message)));

        if ($message->role !== MessageRole::Orb || trim($message->content) === '') {
            return;
        }

        $conversation = $this->routes->for($message);

        if ($conversation instanceof ChannelConversation) {
            $this->outbox->send($conversation, $this->cards->render($message, $this->channels->for($conversation->loadMissing('account')->account->kind)->capabilities()->maxTextLength), "orb:{$message->id}", $message->thread->user_id);
            $turn = $message->runtime_turn_id === null ? null : Turn::query()->find($message->runtime_turn_id);

            if ($turn instanceof Turn && ! $message->failed) {
                $this->outbox->sendFiles($conversation, $this->files->of($turn), "orb:{$message->id}", $message->thread->user_id);
            }
        }

        if (in_array($message->kind, DeliveryRoutes::ROUTABLE, true)) {
            $this->push->toUser($message->thread->user, $this->pushFor($message));
        }
    }

    /** Get the push notification for a decision or task update, opening the card or the task. */
    private function pushFor(Message $message): PushMessage
    {
        $card = $message->card ?? [];
        $approvalId = Cast::string($card['approval_id'] ?? '');
        $taskId = Cast::string($card['task_id'] ?? '');
        $decision = $message->kind === MessageKind::Decision;

        return new PushMessage(
            title: $decision ? 'Orb needs your decision' : Cast::string($card['title'] ?? config()->string('orb.name')),
            body: Str::limit($message->content, self::PUSH_BODY_CHARS),
            link: $decision ? "agent1o1://orb/decisions/{$approvalId}" : ($taskId === '' ? 'agent1o1://orb' : "agent1o1://orb/tasks/{$taskId}"),
            data: array_filter(['kind' => $message->kind->value, 'message_id' => $message->id, 'approval_id' => $approvalId, 'task_id' => $taskId], filled(...)),
        );
    }
}
