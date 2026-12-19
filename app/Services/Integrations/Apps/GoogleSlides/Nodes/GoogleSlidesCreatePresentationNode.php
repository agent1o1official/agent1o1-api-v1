<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSlides\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_slides_create_presentation', category: 'google_slides')]
class GoogleSlidesCreatePresentationNode extends AbstractGoogleSlidesNode
{
    public function name(): string
    {
        return 'Google Slides: Create Presentation';
    }

    public function description(): string
    {
        return 'Creates a new presentation.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', null, 'Quarterly review'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $presentation = $this->post($context, '/presentations', $config, ['title' => $config['title']]);

        return [
            'presentation_id' => $presentation['presentationId'] ?? null,
            'title' => $presentation['title'] ?? $config['title'],
            'url' => isset($presentation['presentationId']) ? 'https://docs.google.com/presentation/d/'.Cast::string($presentation['presentationId']).'/edit' : null,
        ];
    }
}
