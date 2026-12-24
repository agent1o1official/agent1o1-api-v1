<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Apps\GoogleSheets\GoogleSheetsOptions;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_create_spreadsheet', category: 'google_sheets')]
class GoogleSheetsCreateSpreadsheetNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Create Spreadsheet';
    }

    public function description(): string
    {
        return 'Creates a new spreadsheet, optionally with a header row.';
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
                'title' => Field::text('Title', 'The name of the new spreadsheet.', 'Weekly report'),
                'sheet_title' => Field::text('First tab name', 'Leave empty to use Google\'s default (Sheet1).', 'Sheet1'),
                'header' => Field::list('Header row', 'Column names written to row 1 of the first tab.', 'Column name'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sheetTitle = trim(Cast::string($config['sheet_title'] ?? ''));

        $created = $this->post($context, '/spreadsheets', $config, array_filter([
            'properties' => ['title' => $config['title']],
            'sheets' => $sheetTitle !== '' ? [['properties' => ['title' => $sheetTitle]]] : null,
        ]));

        $header = array_values(array_filter((array) ($config['header'] ?? []), fn (mixed $cell): bool => $cell !== null && $cell !== ''));

        if ($header !== []) {
            $tab = self::tabName(Cast::string(data_get($created, 'sheets.0.properties.title')) ?: 'Sheet1');

            $this->post($context, $this->valuesPath([
                'spreadsheet_id' => $created['spreadsheetId'],
                'range' => GoogleSheetsOptions::a1SheetName($tab).'!A1',
            ]).':append?valueInputOption=USER_ENTERED', $config, ['values' => [$header]]);
        }

        return [
            'spreadsheet_id' => $created['spreadsheetId'] ?? null,
            'url' => $created['spreadsheetUrl'] ?? null,
            'title' => data_get($created, 'properties.title') ?? data_get($config, 'title'),
        ];
    }
}
