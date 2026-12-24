<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSlides\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_slides_replace_text', category: 'google_slides')]
class GoogleSlidesReplaceTextNode extends AbstractGoogleSlidesNode
{
    public function name(): string
    {
        return 'Google Slides: Replace Text';
    }

    public function description(): string
    {
        return 'Replaces every occurrence of some text, such as {{name}} placeholders in a template.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['presentation_id', 'replacements'],
            'properties' => [
                ...$this->credentialFields(),
                'presentation_id' => $this->presentationField(),
                'replacements' => Field::keyValue('Replacements', 'Each row replaces the text on the left with the text on the right, e.g. {{name}} → Ada.'),
                'match_case' => Field::boolean('Match upper and lower case', null, true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $requests = [];

        foreach ((array) $config['replacements'] as $find => $replacement) {
            if (Cast::string($find) === '') {
                continue;
            }

            $requests[] = ['replaceAllText' => [
                'containsText' => ['text' => Cast::string($find), 'matchCase' => (bool) ($config['match_case'] ?? true)],
                'replaceText' => Cast::string($replacement),
            ]];
        }

        if ($requests === []) {
            throw new InvalidArgumentException('Google Slides: add at least one text to replace.');
        }

        $response = $this->post($context, $this->presentationPath($config).':batchUpdate', $config, ['requests' => $requests]);

        return [
            'presentation_id' => $response['presentationId'] ?? $config['presentation_id'],
            'occurrences_changed' => array_sum(array_map(
                fn (array $reply): int => Cast::int(data_get($reply, 'replaceAllText.occurrencesChanged') ?? 0),
                Cast::rows($response['replies'] ?? []),
            )),
        ];
    }
}
