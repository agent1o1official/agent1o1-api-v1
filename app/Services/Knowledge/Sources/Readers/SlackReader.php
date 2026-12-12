<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/** Read a channel's messages as one document per day, from the day of the last sync, or the last 30 days at first. */
final class SlackReader implements KnowledgeReader
{
    use ReadsThroughNodes;

    public function configRules(): array
    {
        return [
            'config.channel' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9]+$/'],
            'config.channel_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** Read the channel's days since the cursor; the day of the last sync is read again in full. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $channel = Cast::string($source->config['channel'] ?? '');
        $since = $source->sync_cursor !== null ? Date::createFromTimestamp((int) $source->sync_cursor)->startOfDay() : now()->subDays(30)->startOfDay();

        $messages = collect(Cast::rows($this->node($source, 'slack_get_channel_history', ['channel' => $channel, 'oldest' => (string) $since->getTimestamp(), 'limit' => min($limit * 20, 1000)])['messages'] ?? []))
            ->reject(fn (array $message): bool => isset($message['subtype']) || trim(Cast::string($message['text'] ?? '')) === '')
            ->sortBy(fn (array $message): float => Cast::float($message['ts'] ?? 0));

        $name = Cast::string($source->config['channel_name'] ?? null) ?: $channel;

        $documents = array_values($messages
            ->groupBy(fn (array $message): string => Date::createFromTimestamp(Cast::int($message['ts'] ?? 0))->toDateString())
            ->map(fn (Collection $day, string $date): KnowledgeDocument => new KnowledgeDocument(
                "{$channel}:{$date}",
                "#{$name}: {$date}",
                $day->map(fn (array $message): string => Date::createFromTimestamp(Cast::int($message['ts'] ?? 0))->format('H:i').' '.(Cast::string($message['user'] ?? '') ?: 'someone').': '.Cast::string($message['text'] ?? ''))->implode("\n"),
            ))
            ->all());

        $latest = $messages->last();

        return new KnowledgeBatch($documents, $latest !== null ? (string) Cast::int($latest['ts'] ?? 0) : null);
    }
}
