<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_append_values', category: 'google_sheets')]
class GoogleSheetsAppendValuesNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Append Values';
    }

    public function description(): string
    {
        return 'Appends a row of values to a spreadsheet range.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['spreadsheet_id', 'range', 'values'],
            'properties' => [
                ...$this->credentialFields(),
                'spreadsheet_id' => Field::dynamic('Spreadsheet', 'google_sheets.spreadsheets', 'Pick a spreadsheet, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
                'range' => Field::dynamic('Sheet / range', 'google_sheets.sheets', 'Pick a sheet tab to use the whole sheet, or type an A1 range such as Sheet1!A1:D10.', 'Sheet1!A1:D10', dependsOn: ['spreadsheet_id']),
                'values' => Field::list('Row values', 'One row of cell values, left to right (column A first).', 'Value'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $endpoint = $this->valuesPath($config).':append'
            .'?valueInputOption=USER_ENTERED';

        return $this->post($context, $endpoint, $config, [
            'values' => [$config['values']],
        ]);
    }
}
