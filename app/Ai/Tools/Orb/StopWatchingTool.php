<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\ReplyWatchStatus;
use App\Models\Orb\ReplyWatch;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Inbox\ReplyWatches;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** List the email threads the member waits on, and stop watching one. */
final readonly class StopWatchingTool implements Tool
{
    public const string NAME = 'stop_watching';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Stops watching an email thread, by the id watch_for_reply gave. Without an id it lists what is being watched.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $waiting = resolve(ReplyWatches::class)->waiting($this->session->workspace_id, (string) $this->session->user_id);
        $id = $request->string('id')->toString();

        if (! Str::isUuid($id)) {
            $lines = $waiting->oldest('remind_at')->get()->map(fn (ReplyWatch $watch): string => "- [{$watch->id}] ".Cast::string($watch->getAttribute('subject') ?? 'an email thread').", reminder on {$watch->remind_at->toFormattedDateString()}");

            return $lines->isEmpty() ? 'Nothing is being watched.' : $lines->implode("\n");
        }

        return $waiting->whereKey($id)->update(['status' => ReplyWatchStatus::Stopped]) === 1 ? 'Stopped.' : 'That thread isn\'t being watched.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()];
    }
}
