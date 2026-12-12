<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_get_spreadsheet_info', category: 'google_sheets')]
class GoogleSheetsGetSpreadsheetInfoNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Get Spreadsheet Info';
    }

    public function description(): string
    {
        return 'Returns a spreadsheet\'s title, link and the list of its tabs.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['spreadsheet_id'],
            'properties' => [
                ...$this->credentialFields(),
                'spreadsheet_id' => Field::dynamic('Spreadsheet', 'google_sheets.spreadsheets', 'Pick a spreadsheet, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $spreadsheet = $this->get($context, $this->spreadsheetPath($config), $config, [
            'fields' => 'spreadsheetId,spreadsheetUrl,properties(title,locale,timeZone),sheets.properties(sheetId,title,index,gridProperties(rowCount,columnCount))',
        ]);

        return [
            'spreadsheet_id' => $spreadsheet['spreadsheetId'] ?? $config['spreadsheet_id'],
            'title' => data_get($spreadsheet, 'properties.title'),
            'url' => $spreadsheet['spreadsheetUrl'] ?? null,
            'locale' => data_get($spreadsheet, 'properties.locale'),
            'time_zone' => data_get($spreadsheet, 'properties.timeZone'),
            'sheets' => array_map(fn (array $sheet): array => [
                'sheet_id' => data_get($sheet, 'properties.sheetId'),
                'title' => data_get($sheet, 'properties.title'),
                'index' => data_get($sheet, 'properties.index'),
                'row_count' => data_get($sheet, 'properties.gridProperties.rowCount'),
                'column_count' => data_get($sheet, 'properties.gridProperties.columnCount'),
            ], Cast::rows($spreadsheet['sheets'] ?? [])),
        ];
    }
}
