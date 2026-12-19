<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_sheets_lookup_rows', category: 'google_sheets')]
class GoogleSheetsLookupRowsNode extends AbstractGoogleSheetsNode
{
    public function name(): string
    {
        return 'Google Sheets: Lookup Rows';
    }

    public function description(): string
    {
        return 'Finds the rows whose value in a column matches, using the first row as column names.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['spreadsheet_id', 'range', 'column', 'value'],
            'properties' => [
                ...$this->credentialFields(),
                'spreadsheet_id' => Field::dynamic('Spreadsheet', 'google_sheets.spreadsheets', 'Pick a spreadsheet, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
                'range' => Field::dynamic('Sheet / range', 'google_sheets.sheets', 'The tab to search. Its first row must hold the column names.', 'Sheet1', dependsOn: ['spreadsheet_id']),
                'column' => Field::text('Column name', 'Exactly as written in the first row.', 'Email'),
                'value' => Field::text('Value to find', 'Matches the whole cell, ignoring upper and lower case.', 'ada@example.com'),
                'max_results' => Field::integer('Max rows', 'Stop after this many matches.', 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $values = array_values((array) ($this->get($context, $this->valuesPath($config), $config)['values'] ?? []));
        $header = Cast::strings(array_shift($values));
        $column = array_search(Cast::string($config['column']), $header, true);

        if ($column === false) {
            return ['rows' => [], 'count' => 0, 'column_found' => false];
        }

        $needle = mb_strtolower(trim(Cast::string($config['value'])));
        $limit = max(1, Cast::int($config['max_results'] ?? 100));
        $rows = [];

        foreach ($values as $index => $cells) {
            $cells = (array) $cells;

            if (mb_strtolower(trim(Cast::string($cells[$column] ?? ''))) !== $needle) {
                continue;
            }

            // The header is row 1 and `$index` is zero-based after removing it.
            $row = ['_row' => $index + 2];

            foreach ($header as $position => $name) {
                $row[$name !== '' ? $name : 'column_'.($position + 1)] = $cells[$position] ?? null;
            }

            $rows[] = $row;

            if (count($rows) >= $limit) {
                break;
            }
        }

        return ['rows' => $rows, 'count' => count($rows), 'column_found' => true];
    }
}
