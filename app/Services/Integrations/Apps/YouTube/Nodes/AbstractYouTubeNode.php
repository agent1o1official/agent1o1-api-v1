<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;
use App\Services\Integrations\Nodes\Field;
use RuntimeException;

/**
 * Shared request handling and shaping for the YouTube node family: search,
 * videos, channels, playlists, comments and subscriptions.
 */
abstract class AbstractYouTubeNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://www.googleapis.com/youtube/v3';
    }

    protected function appName(): string
    {
        return 'YouTube';
    }

    /**
     * A video's id from a search result, a playlist item or a video resource.
     *
     * @param  array<string, mixed>  $item
     */
    protected function videoId(array $item): ?string
    {
        $id = $item['id'] ?? null;

        $videoId = data_get($item, 'contentDetails.videoId') ?? data_get($item, 'snippet.resourceId.videoId') ?? (is_array($id) ? ($id['videoId'] ?? null) : $id);

        return is_scalar($videoId) && (string) $videoId !== '' ? (string) $videoId : null;
    }

    /**
     * A video in the flat shape the nodes return.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array<string, mixed>
     */
    protected function video(array $item): array
    {
        $id = $this->videoId($item);
        $snippet = (array) ($item['snippet'] ?? []);

        return array_filter([
            'video_id' => $id,
            'title' => $snippet['title'] ?? null,
            'description' => $snippet['description'] ?? null,
            'channel_id' => $snippet['channelId'] ?? $snippet['videoOwnerChannelId'] ?? null,
            'channel_title' => $snippet['channelTitle'] ?? null,
            'published_at' => data_get($item, 'contentDetails.videoPublishedAt') ?? data_get($snippet, 'publishedAt'),
            'thumbnail' => data_get($snippet, 'thumbnails.high.url') ?? data_get($snippet, 'thumbnails.default.url'),
            'url' => $id !== null ? "https://www.youtube.com/watch?v={$id}" : null,
            'duration' => data_get($item, 'contentDetails.duration'),
            'views' => data_get($item, 'statistics.viewCount') !== null ? Cast::int(data_get($item, 'statistics.viewCount')) : null,
            'likes' => data_get($item, 'statistics.likeCount') !== null ? Cast::int(data_get($item, 'statistics.likeCount')) : null,
            'comments' => data_get($item, 'statistics.commentCount') !== null ? Cast::int(data_get($item, 'statistics.commentCount')) : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The "uploads" playlist of a channel, which lists every public video in
     * upload order. A channel ID `UCxxxx` has the uploads playlist `UUxxxx`.
     */
    protected function uploadsPlaylistId(string $channelId): string
    {
        return str_starts_with($channelId, 'UC') ? 'UU'.substr($channelId, 2) : $channelId;
    }

    /**
     * The video ID from a watch, share, shorts or embed link, or the ID itself.
     */
    protected function videoIdFromLink(string $value): string
    {
        $value = trim($value);

        if (preg_match('~(?:v=|youtu\.be/|/embed/|/shorts/)([A-Za-z0-9_-]{11})~', $value, $match) === 1) {
            return $match[1];
        }

        return $value;
    }

    /**
     * A playlist in the flat shape the nodes return.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array<string, mixed>
     */
    protected function playlist(array $item): array
    {
        $id = $item['id'] ?? null;
        $snippet = (array) ($item['snippet'] ?? []);

        return array_filter([
            'playlist_id' => $id,
            'title' => $snippet['title'] ?? null,
            'description' => $snippet['description'] ?? null,
            'channel_id' => $snippet['channelId'] ?? null,
            'channel_title' => $snippet['channelTitle'] ?? null,
            'published_at' => $snippet['publishedAt'] ?? null,
            'privacy' => data_get($item, 'status.privacyStatus'),
            'video_count' => data_get($item, 'contentDetails.itemCount') !== null ? Cast::int(data_get($item, 'contentDetails.itemCount')) : null,
            'url' => $id !== null ? 'https://www.youtube.com/playlist?list='.Cast::string($id) : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * A subscription in the flat shape the nodes return. `$subscriberSide` is
     * true for the people who subscribed to the account's channel, where the
     * channel of interest is the subscriber rather than the one subscribed to.
     *
     * @param  array<string, mixed>  $item
     *
     * @return array<string, mixed>
     */
    protected function subscription(array $item, bool $subscriberSide = false): array
    {
        $snippet = (array) ($item['snippet'] ?? []);
        $subscriber = (array) ($item['subscriberSnippet'] ?? []);
        $channelId = $subscriberSide ? (data_get($subscriber, 'channelId')) : (data_get($snippet, 'resourceId.channelId'));

        return array_filter([
            'subscription_id' => $item['id'] ?? null,
            'channel_id' => $channelId,
            'title' => $subscriberSide ? ($subscriber['title'] ?? null) : ($snippet['title'] ?? null),
            'description' => $subscriberSide ? ($subscriber['description'] ?? null) : ($snippet['description'] ?? null),
            'thumbnail' => ($subscriberSide ? (data_get($subscriber, 'thumbnails.default.url')) : (data_get($snippet, 'thumbnails.default.url'))),
            'subscribed_at' => $snippet['publishedAt'] ?? null,
            'url' => $channelId !== null ? 'https://www.youtube.com/channel/'.Cast::string($channelId) : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Who can see a video or a playlist.
     *
     * @return array<string, mixed>
     */
    protected function privacyField(?string $default = null, ?string $description = null): array
    {
        return Field::select('Visibility', [
            'public' => 'Public',
            'unlisted' => 'Unlisted (anyone with the link)',
            'private' => 'Private',
        ], $description, $default);
    }

    /**
     * A channel's ID from an ID or an @handle.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws RuntimeException when the handle matches no channel
     */
    protected function resolveChannelId(NodeContext $context, array $config, string $channel): string
    {
        $channel = trim($channel);

        if (! str_starts_with($channel, '@')) {
            return $channel;
        }

        $id = data_get($this->get($context, '/channels', $config, ['part' => 'id', 'forHandle' => $channel]), 'items.0.id');

        if (! is_string($id)) {
            throw new RuntimeException("YouTube: no channel found with the handle \"{$channel}\".");
        }

        return $id;
    }
}
