<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'typeform_create_form', category: 'typeform')]
class TypeformCreateFormNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Create Form';
    }

    public function description(): string
    {
        return 'Creates a form from a title and a list of questions in Typeform\'s own JSON (type, title, properties).';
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
                'title' => Field::text('Title', null, 'Customer survey'),
                'fields' => Field::json('Questions', 'A list such as [{"type": "short_text", "title": "Your name?"}, {"type": "email", "title": "Your email?"}].', 'array'),
                'workspace_id' => Field::dynamic('Workspace', 'typeform.workspaces', 'Create it in this workspace. Leave empty for the default one.', 'My workspace'),
                'hidden' => Field::advanced(Field::list('Hidden fields', 'Names of values to pass in the link, e.g. utm_source.', 'utm_source')),
                'settings' => Field::advanced(Field::json('Settings (JSON)', 'Typeform settings, e.g. {"language": "en", "is_public": true}.')),
                'definition' => Field::advanced(Field::json('Full definition (JSON)', 'Anything else the Create Form API takes (welcome_screens, thankyou_screens, logic, theme). Merged with the settings above.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $title = $this->requiredString($config, 'title', 'The title');
        $fields = array_values($this->decoded($config['fields'] ?? null, 'The questions') ?? []);

        foreach ($fields as $field) {
            if (! is_array($field) || blank($field['type'] ?? null) || blank($field['title'] ?? null)) {
                throw new InvalidArgumentException('Every question needs a type and a title.');
            }
        }

        $hidden = array_values(array_filter(array_map(fn (mixed $value): string => trim(Cast::string($value)), is_array($config['hidden'] ?? null) ? $config['hidden'] : explode(',', Cast::string($config['hidden'] ?? '')))));
        $body = [
            ...$this->decoded($config['definition'] ?? null, 'The full definition') ?? [],
            'title' => $title,
            'fields' => $fields === [] ? null : $fields,
            'hidden' => $hidden === [] ? null : $hidden,
            'settings' => $this->decoded($config['settings'] ?? null, 'The settings'),
            'workspace' => filled($config['workspace_id'] ?? null) ? ['href' => $this->workspaceHref($context, $config, Cast::string($config['workspace_id']))] : null,
        ];

        return $this->shapeForm(Cast::array($this->typeform($context, $config, 'POST', '/forms', array_filter(Cast::array($body), fn (mixed $value): bool => $value !== null))));
    }

    /**
     * Typeform names a workspace by its link, not its id.
     *
     * @param  array<string, mixed>  $config
     */
    private function workspaceHref(NodeContext $context, array $config, string $id): string
    {
        return $this->host($context, $config).'/workspaces/'.rawurlencode($id);
    }
}
