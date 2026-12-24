<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_forms_get_response', category: 'google_forms')]
class GoogleFormsGetResponseNode extends AbstractGoogleFormsNode
{
    public function name(): string
    {
        return 'Google Forms: Get Response';
    }

    public function description(): string
    {
        return 'Reads one response, with every answer next to its question.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'response_id'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'response_id' => Field::text('Response ID', 'The "response_id" from List Responses or a trigger.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, $this->formPath($config).'/responses/'.rawurlencode(Cast::string($config['response_id'])), $config);

        return $this->response($response, $this->questionTitles($this->fetchForm($context, $config)));
    }
}
