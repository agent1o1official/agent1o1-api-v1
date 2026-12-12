<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_clear_range', category: 'google_sheets')]
class GoogleSheetsClearRangeNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Clear Range';
    }

    public function description(): string
    {
        return 'Empties the values in a range. Formatting is kept.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['spreadsheet_id', 'range'],
            'properties' => [
                ...$this->credentialFields(),
                'spreadsheet_id' => Field::dynamic('Spreadsheet', 'google_sheets.spreadsheets', 'Pick a spreadsheet, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
                'range' => Field::dynamic('Sheet / range', 'google_sheets.sheets', 'Pick a sheet tab to clear the whole sheet, or type an A1 range such as Sheet1!A2:D100.', 'Sheet1!A2:D100', dependsOn: ['spreadsheet_id']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, $this->valuesPath($config).':clear', $config);
    }
}
