<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_forms_update_form_info', category: 'google_forms')]
class GoogleFormsUpdateFormInfoNode extends AbstractGoogleFormsNode
{
    public function name(): string
    {
        return 'Google Forms: Update Form Info';
    }

    public function description(): string
    {
        return 'Changes a form\'s title or description. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'title' => Field::text('Title', 'Leave empty to keep it.'),
                'description' => Field::textarea('Description', 'Leave empty to keep it.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $info = [];

        foreach (['title', 'description'] as $key) {
            if (trim(Cast::string($config[$key] ?? '')) !== '') {
                $info[$key] = trim(Cast::string($config[$key]));
            }
        }

        if ($info === []) {
            throw new InvalidArgumentException('Change at least the title or the description.');
        }

        $this->post($context, $this->formPath($config).':batchUpdate', $config, ['requests' => [
            ['updateFormInfo' => ['info' => $info, 'updateMask' => implode(',', array_keys($info))]],
        ]]);

        return ['updated' => true, 'form_id' => Cast::string($config['form_id']), ...$info];
    }
}
