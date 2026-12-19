<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Orb\Inbox\ReplyWatches;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Watch an email thread the member waits on, and remind them when nobody replies. */
final readonly class WatchForReplyTool implements Tool
{
    public const string NAME = 'watch_for_reply';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Watches an email thread the person is waiting on and reminds them if nobody replies within some days. Needs the thread id from the email tool. Watching the same thread again moves its date.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['workspace', 'user']);

        return $session->user instanceof User
            ? resolve(ReplyWatches::class)->watch($session->workspace, $session->user, $request->string('thread_id')->toString(), $request->integer('days', 3), $request->filled('subject') ? $request->string('subject')->toString() : null, $request->filled('note') ? $request->string('note')->toString() : null)
            : 'This chat has no member to remind.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['thread_id' => $schema->string()->required(), 'days' => $schema->integer()->description('Days to wait; 3 unless they say.'), 'subject' => $schema->string()->description('The email subject, shown in the reminder.'), 'note' => $schema->string()->description('Why it matters, shown in the reminder.')];
    }
}
