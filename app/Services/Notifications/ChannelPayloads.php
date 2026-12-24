<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\ChannelType;
use Illuminate\Support\Str;

/** Shape a notification for each kind of channel: Slack text, Discord content, or our webhook JSON. */
final class ChannelPayloads
{
    /**
     * Build the payload.
     *
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    public function build(ChannelType $type, string $eventKey, string $category, string $severity, ?string $workspaceId, string $title, ?string $body, ?string $actionUrl, array $data): array
    {
        $text = trim(implode("\n", array_filter(["*{$title}*", $body, $actionUrl])));

        return match ($type) {
            // Slack reads angle brackets as commands, so a title could otherwise ping the whole channel.
            ChannelType::Slack => ['text' => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text)],
            ChannelType::Discord => ['content' => Str::limit(str_replace('*', '**', $text), 1990), 'allowed_mentions' => ['parse' => []]],
            ChannelType::Webhook => [
                'id' => (string) Str::uuid7(),
                'version' => config()->integer('notifications.channels.payload_version'),
                'type' => $eventKey,
                'category' => $category,
                'severity' => $severity,
                'workspace_id' => $workspaceId,
                'title' => $title,
                'body' => $body,
                'action_url' => $actionUrl,
                'data' => $data,
                'occurred_at' => now()->toIso8601String(),
            ],
        };
    }
}
