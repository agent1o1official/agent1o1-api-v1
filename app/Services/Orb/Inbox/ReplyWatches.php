<?php

declare(strict_types=1);

namespace App\Services\Orb\Inbox;

use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ReplyWatchStatus;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\InboxUnavailable;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\ReplyWatch;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Delivery;
use App\Services\Orb\Threads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/** Watch email threads a member waits on, and remind them in their main chat when nobody replied in time. */
final readonly class ReplyWatches
{
    private const int MAX_WAITING = 50;

    private const int MAX_DAYS = 90;

    public function __construct(private Inboxes $inboxes, private Threads $threads, private Delivery $delivery) {}

    /** Watch a thread, or move the date of one already watched, getting what to tell the model. */
    public function watch(Workspace $workspace, User $user, string $mailThread, int $days, ?string $subject, ?string $note): string
    {
        if (trim($mailThread) === '') {
            return 'Nothing is watched: give the thread id the email tool returned.';
        }

        if (! $this->inboxes->account($this->inboxes->for($workspace, $user)) instanceof ConnectorCredential) {
            return 'This needs their own Gmail or Outlook: ask them to connect it in Apps first.';
        }

        $watch = $this->waiting($workspace->id, $user->id)->where('mail_thread_id', $mailThread)->first();

        if (! $watch instanceof ReplyWatch && $this->waiting($workspace->id, $user->id)->count() >= self::MAX_WAITING) {
            return 'Too many threads are watched already. Stop one first.';
        }

        $days = max(1, min($days, self::MAX_DAYS));
        $watch ??= new ReplyWatch(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'mail_thread_id' => $mailThread]);
        $watch->fill(array_filter(['subject' => $subject === null ? null : Str::limit(Str::squish($subject), 200, ''), 'note' => $note === null ? null : Str::limit(Str::squish($note), 500, '')], filled(...)));
        $watch->fill(['remind_at' => now()->addDays($days)])->save();

        return "Watching; id {$watch->id}. They'll be reminded in {$days} ".Str::plural('day', $days).' if nobody replies.';
    }

    /**
     * Get the threads a member still waits on.
     *
     * @return Builder<ReplyWatch>
     */
    public function waiting(string $workspaceId, string $userId): Builder
    {
        return ReplyWatch::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->where('status', ReplyWatchStatus::Waiting);
    }

    /** Settle a watch whose date has come; a mailbox that can't be read leaves it for the next check. */
    public function check(ReplyWatch $watch): void
    {
        if (! ($watch->workspace->roleOf($watch->user)?->has(Permission::AssistantUse) ?? false)) {
            $watch->update(['status' => ReplyWatchStatus::Stopped]);

            return;
        }

        try {
            $replied = $this->inboxes->open($this->inboxes->for($watch->workspace, $watch->user))->hasReplySince(Cast::string($watch->getAttribute('mail_thread_id')), $watch->created_at ?? now());
        } catch (InboxUnavailable) {
            $watch->update(['status' => ReplyWatchStatus::Stopped]);

            return;
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        $watch->update(['status' => $replied ? ReplyWatchStatus::Replied : ReplyWatchStatus::Reminded]);

        if (! $replied) {
            $this->remind($watch);
        }
    }

    /** Tell the member, in their main chat. */
    private function remind(ReplyWatch $watch): void
    {
        $subject = $watch->getAttribute('subject');
        $note = $watch->getAttribute('note');
        $thread = $this->threads->main($watch->workspace_id, $watch->user_id);
        $message = $thread->messages()->create([
            'role' => MessageRole::Orb,
            'content' => 'Nobody has replied to '.(is_string($subject) ? "\"{$subject}\"" : 'an email you are waiting on').' yet.'.(is_string($note) ? " Your note: {$note}" : '').' Want me to write a nudge?',
            'source' => 'orb',
        ]);
        $thread->forceFill(['last_message_at' => now()])->save();
        $this->delivery->send($message);
    }
}
