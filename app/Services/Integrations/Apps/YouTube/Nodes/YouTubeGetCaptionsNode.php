<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'google_youtube_get_captions', category: 'google_youtube')]
class YouTubeGetCaptionsNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Get Captions';
    }

    public function description(): string
    {
        return 'Reads the captions (transcript) of one of your own videos. YouTube only gives captions to the video\'s owner. Costs about 250 quota units.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['video_id'],
            'properties' => [
                ...$this->credentialFields(),
                'video_id' => Field::text('Video ID or link', 'A video on the connected account\'s channel.', 'dQw4w9WgXcQ'),
                'language' => Field::text('Language', 'A language code such as en. Leave empty to use the first caption track.', 'en'),
                'format' => Field::select('Format', ['srt' => 'SubRip (.srt)', 'vtt' => 'WebVTT (.vtt)'], null, 'srt'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $videoId = $this->videoIdFromLink(Cast::string($config['video_id']));
        $language = strtolower(trim(Cast::string($config['language'] ?? '')));

        $tracks = Cast::rows($this->get($context, '/captions', $config, ['part' => 'snippet', 'videoId' => $videoId])['items'] ?? []);

        $track = collect($tracks)->first(fn (array $item): bool => $language === '' || strtolower(Cast::string(data_get($item, 'snippet.language') ?? '')) === $language);

        if (! is_array($track)) {
            throw new RuntimeException("YouTube: no captions found for the video \"{$videoId}\"".($language !== '' ? " in \"{$language}\"" : '').'.');
        }

        $format = $config['format'] ?? 'srt';

        return [
            'video_id' => $videoId,
            'caption_id' => $track['id'],
            'language' => data_get($track, 'snippet.language'),
            'format' => $format,
            'captions' => $this->getText($context, '/captions/'.rawurlencode(Cast::string($track['id'])), $config, ['tfmt' => $format]),
        ];
    }
}
