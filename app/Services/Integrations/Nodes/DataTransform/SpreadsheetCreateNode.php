<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Data\Integrations\NodeContext;
use App\Services\Artifacts\DocumentRenderer;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Makes an Excel file from rows: a weekly export, a list of leads, a report
 * to attach to an email. Rows come from an earlier step, usually a list of
 * objects such as `{{ nodes.sheet.rows }}`, and become a heading row plus one
 * row per object. Several sheets can be made at once from `sheets`, an object
 * of sheet name to rows.
 *
 * Built by `DocumentRenderer::xlsx()`, so a value starting with `=` is kept
 * as text rather than becoming a live formula: rows built from outside text
 * can't plant `=WEBSERVICE(...)` in the file.
 */
#[AsNode(type: 'spreadsheet_create', category: 'data-transform', icon: 'xls-01')]
class SpreadsheetCreateNode extends PureDataNode
{
    private const int MAX_ROWS = 20000;

    private const int MAX_SHEETS = 20;

    public function name(): string
    {
        return 'Create Spreadsheet';
    }

    public function description(): string
    {
        return 'Makes an Excel file from rows, such as a list of leads or a weekly export, ready to attach to an email or upload.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                'rows' => Field::json('Rows', 'A list of rows, e.g. {{ nodes.sheet.rows }}: objects become a heading row plus one row per object.', 'array'),
                'filename' => Field::text('File name', 'Without the extension.', 'weekly-export'),
                'sheet_name' => Field::text('Sheet name', 'Used when the rows make one sheet.', 'Sheet1'),
                'columns' => Field::advanced(Field::list('Columns', 'Optional. Only these columns, in this order. Leave empty for every column the rows have.')),
                'sheets' => Field::advanced(Field::json('Several sheets', 'Instead of Rows: an object of sheet name to rows, e.g. {"Won": {{ nodes.won.rows }}, "Lost": {{ nodes.lost.rows }}}.', 'object')),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['title' => 'Spreadsheet file', 'description' => 'The .xlsx file: filename, mime_type, size and content_base64. Attach it with {{ nodes.sheet.file }}.'],
                'row_count' => ['title' => 'Row count', 'description' => 'How many rows were written, not counting headings.'],
                'sheet_count' => ['title' => 'Sheet count', 'description' => 'How many sheets the file has.'],
                'size' => ['title' => 'Size', 'description' => 'The file size in bytes.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $rows = filled($config['sheets'] ?? null) ? $this->decoded($config['sheets']) : $this->decoded($config['rows'] ?? null);
        $columns = $this->columns($config['columns'] ?? null);
        $sheets = $this->sheets($rows, trim(Cast::string($config['sheet_name'] ?? '')), $columns);

        $rowCount = array_sum(array_map(fn (array $sheet): int => max(0, count($sheet['rows']) - 1), $sheets));
        $filename = (Str::slug(trim(Cast::string($config['filename'] ?? ''))) ?: 'spreadsheet').'.xlsx';

        $content = resolve(DocumentRenderer::class)->xlsx(json_encode(['sheets' => $sheets], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $file = FilePayload::make($content, $filename, DocumentRenderer::FORMATS['xlsx']);

        return ['file' => $file, 'row_count' => $rowCount, 'sheet_count' => count($sheets), 'size' => $file['size']];
    }

    /**
     * Rows given as JSON text (a pasted list) are read as the list.
     */
    private function decoded(mixed $rows): mixed
    {
        if (is_string($rows) && trim($rows) !== '') {
            $decoded = json_decode($rows, true);

            if (! is_array($decoded)) {
                throw new InvalidArgumentException('Give the rows as a list, e.g. {{ nodes.sheet.rows }} or [{"name": "Ada"}].');
            }

            return $decoded;
        }

        return $rows;
    }

    /**
     * One sheet for a list of rows, or one per entry of a name → rows object.
     * Either form is accepted from either field, as templates resolve to
     * whatever the earlier step returned.
     *
     * @param  list<string>  $columns
     *
     * @return list<array{name: string, rows: list<list<mixed>>}>
     */
    private function sheets(mixed $rows, string $sheetName, array $columns): array
    {
        if (! is_array($rows) || $rows === []) {
            throw new InvalidArgumentException('There are no rows to put in the spreadsheet.');
        }

        if (array_is_list($rows)) {
            return [['name' => $sheetName, 'rows' => $this->table($rows, $columns)]];
        }

        if (count($rows) > self::MAX_SHEETS) {
            throw new InvalidArgumentException('A spreadsheet can have at most '.self::MAX_SHEETS.' sheets here.');
        }

        $sheets = [];

        foreach ($rows as $name => $sheetRows) {
            if (! is_array($sheetRows) || ! array_is_list($sheetRows)) {
                throw new InvalidArgumentException("The rows for the sheet “{$name}” must be a list.");
            }

            $sheets[] = ['name' => Cast::string($name), 'rows' => $this->table($sheetRows, $columns)];
        }

        return $sheets;
    }

    /**
     * Objects become a heading row plus values in heading order. Every key
     * any row has is a column, first seen first, so a row with an extra field
     * doesn't lose it. Plain lists are written as they are.
     *
     * @param  list<mixed>  $rows
     * @param  list<string>  $columns
     *
     * @return list<list<mixed>>
     */
    private function table(array $rows, array $columns): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('There are more than '.number_format(self::MAX_ROWS).' rows. Split them into smaller files.');
        }

        $objects = array_filter($rows, fn (mixed $row): bool => is_array($row) && $row !== [] && ! array_is_list($row));

        if ($objects === []) {
            return array_map(fn (mixed $row): array => array_map($this->cell(...), is_array($row) ? array_values($row) : [$row]), $rows);
        }

        $headers = $columns;

        if ($headers === []) {
            foreach ($objects as $row) {
                foreach (array_keys($row) as $key) {
                    $headers[Cast::string($key)] = Cast::string($key);
                }
            }

            $headers = array_values($headers);
        }

        $table = [$headers];

        foreach ($rows as $row) {
            $row = is_array($row) ? $row : ['value' => $row];
            $table[] = array_map(fn (string $header): mixed => $this->cell($row[$header] ?? null), $headers);
        }

        return $table;
    }

    /**
     * A cell value: scalars as they are, lists and objects as JSON text.
     */
    private function cell(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => $value,
        };
    }

    /**
     * @return list<string>
     */
    private function columns(mixed $columns): array
    {
        if (is_string($columns)) {
            $columns = explode(',', $columns);
        }

        if (! is_array($columns)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(fn (mixed $column): string => trim(Cast::string($column)), $columns), fn (string $column): bool => $column !== '')));
    }
}
