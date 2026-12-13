<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Data\Orb\IncomingMessage;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Artifacts\Artifact;
use App\Models\Orb\Message;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Services\Orb\Delivery;
use App\Services\Orb\OrbHost;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one way in to Orb: save the member's message in their main thread or a topic, remember where to also answer, and start Orb's turn.
 *
 * Every door (the apps, the API, linked channels) builds an IncomingMessage
 * and calls this; there is no per-door version.
 */
final readonly class ReceiveMessage
{
    public function __construct(
        private TurnLoop $loop,
        private Delivery $delivery,
    ) {}

    /**
     * Receive it, getting the member's saved message.
     *
     * @throws OrbUnavailable
     * @throws InsufficientCredits
     */
    public function handle(IncomingMessage $incoming): Message
    {
        if (! ($incoming->workspace->roleOf($incoming->user)?->has(Permission::AssistantUse) ?? false)) {
            throw new OrbUnavailable('You can\'t use Orb in this workspace.');
        }

        $thread = $this->thread($incoming);
        $session = $this->session($thread);

        $message = DB::transaction(function () use ($incoming, $thread): Message {
            $thread->forceFill(['reply_to_conversation_id' => $incoming->replyTo, 'last_message_at' => now()])->save();

            return $thread->messages()->create([
                'role' => MessageRole::User,
                'content' => $incoming->text,
                'attachments' => $incoming->attachments === [] ? null : $incoming->attachments,
                'source' => $incoming->source,
            ]);
        });

        $this->delivery->send($message);
        $turn = $this->loop->send($session, $this->prompt($incoming));
        $message->forceFill(['runtime_turn_id' => $turn->id])->save();

        return $message;
    }

    /**
     * Find the topic named, or the member's main thread, made once.
     *
     * @throws OrbUnavailable
     */
    private function thread(IncomingMessage $incoming): Thread
    {
        if ($incoming->topicId !== null) {
            return Thread::query()->whereKey($incoming->topicId)->where('workspace_id', $incoming->workspace->id)->where('user_id', $incoming->user->id)->whereNull('archived_at')->first()
                ?? throw new OrbUnavailable('That topic isn\'t one of yours.');
        }

        /** @var Thread */
        return Cache::lock("orb-main:{$incoming->workspace->id}:{$incoming->user->id}", 10)->block(5, fn (): Thread => Thread::query()->firstOrCreate(
            ['workspace_id' => $incoming->workspace->id, 'user_id' => $incoming->user->id, 'kind' => ThreadKind::Main],
        ));
    }

    /** Get the runtime session answering a thread, made on its first message. */
    private function session(Thread $thread): Session
    {
        if ($thread->runtimeSession instanceof Session) {
            return $thread->runtimeSession;
        }

        $session = Session::query()->create(['workspace_id' => $thread->workspace_id, 'user_id' => $thread->user_id, 'host' => OrbHost::KEY, 'host_id' => $thread->id, 'title' => $thread->title]);
        $thread->forceFill(['runtime_session_id' => $session->id])->save();

        return $session;
    }

    /** Get what Orb is asked: the text, with the files that came with it named. */
    private function prompt(IncomingMessage $incoming): string
    {
        if ($incoming->attachments === []) {
            return $incoming->text;
        }

        $files = Artifact::query()->whereKey($incoming->attachments)->where('workspace_id', $incoming->workspace->id)->pluck('title')->implode(', ');

        return $files === '' ? $incoming->text : "{$incoming->text}\n\n(Files attached: {$files})";
    }
}
