<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Data\Orb\IncomingMessage;
use App\Enums\Orb\InboxReplyStatus;
use App\Enums\Orb\ThreadKind;
use App\Exceptions\Orb\OrbUnavailable;
use App\Models\Auth\User;
use App\Models\Orb\InboxMessage;
use App\Models\Orb\Message;
use App\Models\Orb\Thread;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Str;

/**
 * Take up a reply Orb suggested for an email: open a topic about that email and start working on the reply with Orb there.
 */
final readonly class OpenInboxSuggestion
{
    /**
     * Create a new action instance.
     */
    public function __construct(private ReceiveMessage $receive) {}

    /**
     * Handle the suggestion, getting the member's first message in the new topic.
     *
     * @throws OrbUnavailable
     */
    public function handle(Workspace $workspace, User $user, InboxMessage $email, ?string $note = null): Message
    {
        $subject = trim((string) $email->subject) === '' ? '(no subject)' : (string) $email->subject;
        $topic = Thread::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'kind' => ThreadKind::Topic,
            'title' => Str::limit("Reply: {$subject}", 120, '…'),
            'notes' => "About the email from {$email->from} with the subject \"{$subject}\".",
        ]);

        $text = "Help me reply to the email from {$email->from} with the subject \"{$subject}\"."
            .($email->reply_status === InboxReplyStatus::Suggested && filled($email->reply) ? "\n\nYou suggested this reply:\n{$email->reply}" : '')
            .(blank($note) ? '' : "\n\n{$note}");

        if ($email->reply_status === InboxReplyStatus::Suggested) {
            $email->update(['reply_status' => InboxReplyStatus::Accepted]);
        }

        return $this->receive->handle(new IncomingMessage($user, $workspace, $text, topicId: $topic->id));
    }
}
