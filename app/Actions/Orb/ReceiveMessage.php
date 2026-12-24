<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Data\Orb\IncomingMessage;
use App\Enums\Orb\MessageRole;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Artifacts\Artifact;
use App\Models\Orb\Message;
use App\Models\Orb\Thread;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Orb\Delivery;
use App\Services\Orb\OrbFileNames;
use App\Services\Orb\Threads;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Database\Eloquent\Builder;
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
        private Threads $threads,
        private CreditGate $credits,
        private OrbFileNames $names,
    ) {}

    /**
     * Receive it, getting the member's saved message.
     *
     * @throws OrbUnavailable
     * @throws InsufficientCredits
     */
    public function handle(IncomingMessage $incoming): Message
    {
        if (! $incoming->workspace->allows($incoming->user, Permission::AssistantUse)) {
            throw new OrbUnavailable('You can\'t use Orb in this workspace.');
        }

        $this->credits->assertCanSpend($incoming->workspace, countHolds: false);

        $thread = $this->thread($incoming);
        $files = $this->files($incoming);
        $session = $this->threads->session($thread);

        $message = DB::transaction(function () use ($incoming, $thread, $files): Message {
            $thread->forceFill(['reply_to_conversation_id' => $incoming->replyTo, 'last_message_at' => now()])->save();

            return $thread->messages()->create([
                'role' => MessageRole::User,
                'content' => $incoming->text,
                'attachments' => $files === [] ? null : array_keys($files),
                'source' => $incoming->source,
            ]);
        });

        $this->delivery->send($message);
        $turn = $this->loop->send($session, $this->prompt($incoming->text, $files), attachments: array_keys($files));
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
            return Thread::query()->whereKey($incoming->topicId)->where('workspace_id', $incoming->workspace->id)->where('user_id', $incoming->user->id)->whereNull('archived_at')->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first()
                ?? throw new OrbUnavailable('That topic isn\'t one of yours.');
        }

        return $this->threads->main($incoming->workspace->id, $incoming->user->id);
    }

    /**
     * Get the files sent that the member may open, by id, as Orb is told of them.
     *
     * @return array<string, string>
     */
    private function files(IncomingMessage $incoming): array
    {
        if ($incoming->attachments === []) {
            return [];
        }

        $canManage = $incoming->workspace->allows($incoming->user, Permission::ArtifactManage);

        return Artifact::query()->whereKey($incoming->attachments)->where('workspace_id', $incoming->workspace->id)->accessibleBy($incoming->user, $canManage)->get()
            ->mapWithKeys(fn (Artifact $file): array => [$file->id => $this->names->for($file, $incoming->user)])->all();
    }

    /**
     * Get what Orb is asked: the text, with the files that came with it named.
     *
     * @param  array<string, string>  $files
     */
    private function prompt(string $text, array $files): string
    {
        return $files === [] ? $text : trim("{$text}\n\n(Files attached: ".implode(', ', $files).')');
    }
}
