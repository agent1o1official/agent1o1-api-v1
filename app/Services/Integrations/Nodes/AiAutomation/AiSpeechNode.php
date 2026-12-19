<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;
use Laravel\Ai\Audio;
use Laravel\Ai\Responses\AudioResponse;

/**
 * Reads text aloud as an audio file: a spoken summary, a voice message, a
 * narration. The file comes out in the shape other steps can attach.
 */
#[AsNode(type: 'ai_speech', category: 'ai-automation', icon: 'volume-high')]
class AiSpeechNode extends AiNode
{
    private const int MAX_CHARACTERS = 4000;

    public function name(): string
    {
        return 'AI Text to Speech';
    }

    public function description(): string
    {
        return 'Reads text aloud and returns an audio file, for a spoken summary, a voice message or a narration.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['text'],
            'properties' => [
                'text' => Field::textarea('Text to speak', 'Up to '.number_format(self::MAX_CHARACTERS).' characters. Use {{templates}} to take it from an earlier step.'),
                'voice' => Field::select('Voice', ['default' => 'Default', 'female' => 'Female', 'male' => 'Male'], null, 'default'),
                'style' => Field::advanced(Field::text('Delivery', 'Optional. How it should sound, e.g. calm and warm.', 'calm and warm')),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['title' => 'Audio file', 'description' => 'The audio as a file: filename, mime_type, size and content_base64. Attach it with {{ nodes.speech.file }}.'],
                'size' => ['title' => 'Size', 'description' => 'The file size in bytes.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $text = $this->requiredText($config, 'text', 'The text to speak');

        if (mb_strlen($text) > self::MAX_CHARACTERS) {
            throw new InvalidArgumentException('The text is too long to speak in one go ('.number_format(mb_strlen($text)).' characters; the limit is '.number_format(self::MAX_CHARACTERS).'). Split it up.');
        }

        $pending = Audio::of($text)->timeout(120);

        $pending = match ($config['voice'] ?? 'default') {
            'female' => $pending->female(),
            'male' => $pending->male(),
            default => $pending,
        };

        if (filled($config['style'] ?? null)) {
            $pending = $pending->instructions(trim(Cast::string($config['style'])));
        }

        ['result' => $response, 'usage' => $usage] = $this->media($context, 'audio', fn (string $provider): AudioResponse => $pending->generate($provider));
        $mime = $response->mimeType() ?: 'audio/mpeg';
        $file = FilePayload::make($response->content(), 'speech.'.(str_contains($mime, 'wav') ? 'wav' : (str_contains($mime, 'ogg') ? 'ogg' : 'mp3')), $mime);

        return ['file' => $file, 'size' => $file['size'], 'usage' => $usage];
    }
}
