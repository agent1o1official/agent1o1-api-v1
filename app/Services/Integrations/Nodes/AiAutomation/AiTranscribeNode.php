<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;
use Laravel\Ai\Responses\Data\TranscriptionSegment;
use Laravel\Ai\Responses\TranscriptionResponse;
use Laravel\Ai\Transcription;

/**
 * Turns a recording (a call, a voice note, a meeting) into text with the
 * workspace's transcription provider.
 */
#[AsNode(type: 'ai_transcribe', category: 'ai-automation', icon: 'speech-to-text')]
class AiTranscribeNode extends AiNode
{
    public function name(): string
    {
        return 'AI Transcribe Audio';
    }

    public function description(): string
    {
        return 'Turns an audio recording, such as a call, a voice note or a meeting, into text, with timestamped segments.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...FilePayload::inputFields('Recording'),
                'language' => Field::text('Language', 'Optional. The spoken language as a code or name, e.g. en. Leave empty to detect it.', 'en'),
                'speakers' => Field::advanced(Field::boolean('Tell speakers apart', 'Label who is speaking when the provider supports it.')),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['title' => 'Transcript', 'description' => 'The full transcript.'],
                'segments' => ['title' => 'Segments', 'description' => 'The transcript in timed pieces, with the speaker when known.'],
                'usage' => self::usageSchema(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $file = FilePayload::read($config);

        if (! str_starts_with($file['mime_type'], 'audio/') && ! str_starts_with($file['mime_type'], 'video/') && $file['mime_type'] !== 'application/ogg') {
            throw new InvalidArgumentException("This step transcribes audio or video, not {$file['mime_type']}.");
        }

        $pending = Transcription::fromBase64(base64_encode($file['content']), $file['mime_type'])->timeout(120);

        if (filled($config['language'] ?? null)) {
            $pending = $pending->language(trim(Cast::string($config['language'])));
        }

        if ((bool) ($config['speakers'] ?? false)) {
            $pending = $pending->diarize();
        }

        ['result' => $response, 'usage' => $usage] = $this->media($context, 'transcription', fn (string $provider): TranscriptionResponse => $pending->generate($provider));

        return [
            'text' => trim($response->text),
            'segments' => $response->segments->map(fn (TranscriptionSegment $segment): array => $segment->toArray())->values()->all(),
            'usage' => $usage,
        ];
    }
}
