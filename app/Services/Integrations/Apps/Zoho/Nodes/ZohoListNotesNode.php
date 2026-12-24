<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_list_notes', category: 'zoho')]
class ZohoListNotesNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: List Notes';
    }

    public function description(): string
    {
        return 'Lists the notes on a record.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['module', 'record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'module' => Field::dynamic('On a', 'zoho.modules', null, 'Leads', allowCustom: true),
                'record_id' => Field::text('Record id', 'An id from a previous step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $module = $this->apiName(Cast::string($config['module'] ?? ''));
        $id = $this->recordId($config);
        $response = $this->zohoResponse($context, $config, 'GET', "/{$module}/{$id}/Notes", ['fields' => 'Note_Title,Note_Content,Created_Time,Owner']);

        if ($response->status() !== 204) {
            $this->assertOk($response);
        }

        $notes = array_values(array_filter((array) ($response->json('data') ?? []), is_array(...)));

        return ['notes' => array_map(fn (array $note): array => ['id' => isset($note['id']) ? Cast::string($note['id']) : null, 'title' => $note['Note_Title'] ?? null, 'content' => $note['Note_Content'] ?? null, 'created_at' => $note['Created_Time'] ?? null, 'author' => data_get($note, 'Owner.name')], $notes), 'count' => count($notes)];
    }
}
