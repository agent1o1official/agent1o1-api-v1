<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;
use Laravel\Ai\Image;
use Laravel\Ai\Responses\ImageResponse;

/**
 * Makes an image from a description. The file comes out in the shape other
 * steps can attach to an email or post.
 */
#[AsNode(type: 'ai_image', category: 'ai-automation', icon: 'image-add-01')]
class AiImageNode extends AiNode
{
    private const int MAX_PROMPT_CHARACTERS = 4000;

    public function name(): string
    {
        return 'AI Generate Image';
    }

    public function description(): string
    {
        return 'Creates an image from a description, such as a product shot, an illustration or a social graphic, and returns it as a file.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['prompt'],
            'properties' => [
                'prompt' => Field::textarea('Describe the image', 'Subject, setting, style and mood. Use {{templates}} to take it from an earlier step.'),
                'shape' => Field::select('Shape', ['square' => 'Square', 'landscape' => 'Landscape', 'portrait' => 'Portrait'], null, 'square'),
                'quality' => Field::advanced(Field::select('Quality', ['standard' => 'Standard', 'high' => 'High'], 'High takes longer and costs the provider more.', 'standard')),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['title' => 'Image file', 'description' => 'The image as a file: filename, mime_type, size and content_base64. Attach it with {{ nodes.image.file }}.'],
                'size' => ['title' => 'Size', 'description' => 'The file size in bytes.'],
                'usage' => self::usageSchema(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $prompt = $this->requiredText($config, 'prompt', 'The description');

        if (mb_strlen($prompt) > self::MAX_PROMPT_CHARACTERS) {
            throw new InvalidArgumentException('The description is too long ('.number_format(mb_strlen($prompt)).' characters; the limit is '.number_format(self::MAX_PROMPT_CHARACTERS).').');
        }

        $pending = Image::of($prompt)->timeout(180);

        $pending = match ($config['shape'] ?? 'square') {
            'landscape' => $pending->landscape(),
            'portrait' => $pending->portrait(),
            default => $pending->square(),
        };

        if (($config['quality'] ?? 'standard') === 'high') {
            $pending = $pending->quality('high');
        }

        ['result' => $response, 'usage' => $usage] = $this->media($context, 'images', fn (string $provider): ImageResponse => $pending->generate($provider));
        $image = $response->firstImage();
        $mime = $image->mime();
        $file = FilePayload::make($image->content(), 'image.'.match ($mime) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        }, $mime);

        return ['file' => $file, 'size' => $file['size'], 'usage' => $usage];
    }
}
