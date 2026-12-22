<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Models\Notifications\ChangelogEntry;
use App\Services\Notifications\ChangelogFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Publish the public changelog as an RSS or JSON Feed, for feed readers and other sites. */
final readonly class ChangelogFeedController
{
    private const int LIMIT = 50;

    public function __construct(private ChangelogFeed $feed) {}

    /** Show it in the format asked for. */
    public function show(string $format): Response|JsonResponse
    {
        $entries = $this->feed->visible(null)->reorder()->latest('published_at')->limit(self::LIMIT)->get();
        $site = rtrim(config()->string('app.frontend_url'), '/');
        $title = config()->string('app.name').' changelog';

        if ($format === 'json') {
            return response()->json([
                'version' => 'https://jsonfeed.org/version/1.1',
                'title' => $title,
                'home_page_url' => "{$site}/changelog",
                'feed_url' => route('internal.changelog.feed', ['format' => 'json']),
                'items' => $entries->map(fn (ChangelogEntry $entry): array => array_filter([
                    'id' => $entry->id,
                    'url' => "{$site}/changelog/{$entry->slug}",
                    'title' => $this->title($entry),
                    'summary' => $entry->summary,
                    'content_html' => $entry->bodyHtml(),
                    'image' => $entry->cover_image_url,
                    'date_published' => $entry->published_at?->toRfc3339String(),
                    'tags' => [$entry->category],
                ], fn (mixed $value): bool => $value !== null))->values()->all(),
            ], 200, ['Content-Type' => 'application/feed+json; charset=utf-8']);
        }

        $items = $entries->map(fn (ChangelogEntry $entry): string => '<item>'
            .'<title>'.e($this->title($entry)).'</title>'
            .'<link>'.e("{$site}/changelog/{$entry->slug}").'</link>'
            .'<guid isPermaLink="false">'.e($entry->id).'</guid>'
            .'<description>'.e($entry->summary).'</description>'
            .'<content:encoded>'.$this->cdata($entry->bodyHtml()).'</content:encoded>'
            .'<category>'.e($entry->category).'</category>'
            .($entry->published_at === null ? '' : '<pubDate>'.$entry->published_at->toRssString().'</pubDate>')
            .'</item>')->implode('');

        return response('<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>'
            .'<title>'.e($title).'</title><link>'.e("{$site}/changelog").'</link><description>'.e("What's new in ".config()->string('app.name')).'</description>'
            .$items.'</channel></rss>', 200, ['Content-Type' => 'application/rss+xml; charset=utf-8']);
    }

    /** Get the entry's title, after its version when it has one. */
    private function title(ChangelogEntry $entry): string
    {
        $version = $entry->getAttribute('version');

        return is_string($version) && $version !== '' ? "{$version}: {$entry->title}" : $entry->title;
    }

    /** Wrap HTML for an XML feed, splitting any marker in it that would end the section early. */
    private function cdata(string $html): string
    {
        return '<![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', $html).']]>';
    }
}
