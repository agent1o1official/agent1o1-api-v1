<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_add_sheet', category: 'google_sheets')]
class GoogleSheetsAddSheetNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Add Sheet Tab';
    }

    public function description(): string
    {
        return 'Adds a new tab to an existing spreadsheet.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['spreadsheet_id', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                'spreadsheet_id' => Field::dynamic('Spreadsheet', 'google_sheets.spreadsheets', 'Pick a spreadsheet, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
                'title' => Field::text('Tab name', 'Must not match an existing tab.', 'April'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->post($context, $this->spreadsheetPath($config).':batchUpdate', $config, [
            'requests' => [['addSheet' => ['properties' => ['title' => $config['title']]]]],
        ]);

        $properties = data_get($response, 'replies.0.addSheet.properties') ?? [];

        return [
            'sheet_id' => data_get($properties, 'sheetId'),
            'title' => data_get($properties, 'title') ?? data_get($config, 'title'),
            'index' => data_get($properties, 'index'),
        ];
    }
}
