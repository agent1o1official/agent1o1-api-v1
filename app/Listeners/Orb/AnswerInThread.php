<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Orb\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Orb\Thread;
use App\Models\Runtime\Message as RuntimeMessage;
use App\Services\Orb\Delivery;
use App\Services\Orb\OrbHost;

/** Put Orb's answer to a turn in its thread and deliver it; a failed turn says so, and a quiet task's "nothing to report" stays unsaid. */
final readonly class AnswerInThread
{
    public function __construct(private Delivery $delivery) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $session = $turn->session;

        if ($session->host !== OrbHost::KEY || $turn->status === TurnStatus::Cancelled) {
            return;
        }

        $thread = Thread::query()->find($session->host_id);

        if (! $thread instanceof Thread) {
            return;
        }

        $failed = $turn->status === TurnStatus::Failed;
        $text = $failed ? ($turn->error ?? 'Something went wrong while answering.') : RuntimeMessage::query()->whereKey($turn->reply_message_id)->value('content');

        if (! is_string($text) || trim($text) === '' || OrbHost::isQuietReply($text)) {
            return;
        }

        $message = $thread->messages()->firstOrCreate(
            ['runtime_turn_id' => $turn->id, 'role' => MessageRole::Orb],
            ['content' => $text, 'source' => 'orb', 'failed' => $failed],
        );
        $thread->forceFill(['last_message_at' => now()])->save();

        if ($message->wasRecentlyCreated) {
            $this->delivery->send($message);
        }
    }
}
