<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Turns a CSV, TSV or spreadsheet (xlsx, xls, ods) into rows a workflow can
 * loop over, filter and send on: one object per row, keyed by the header.
 */
#[AsNode(type: 'csv_parse', category: 'data-transform', icon: 'csv-01')]
class CsvParseNode extends PureDataNode
{
    private const int MAX_ROWS = 20000;

    private const int MAX_COLUMNS = 200;

    private const array SPREADSHEET_TYPES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/zip',
    ];

    public function name(): string
    {
        return 'Spreadsheet Parse';
    }

    public function description(): string
    {
        return 'Turns CSV text or a CSV, Excel or OpenDocument file into rows, one object per row keyed by the column headings.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                'text' => Field::textarea('CSV text', 'Paste CSV or use {{templates}}. Leave empty to read a file instead.'),
                ...FilePayload::inputFields('Spreadsheet'),
                'delimiter' => Field::select('Separator', ['auto' => 'Detect', ',' => 'Comma', ';' => 'Semicolon', "\t" => 'Tab', '|' => 'Pipe'], 'CSV only.', 'auto'),
                'has_header' => Field::boolean('First row is the headings', 'Off gives columns named column_1, column_2 and so on.', true),
                'sheet' => Field::advanced(Field::text('Sheet', 'Excel or OpenDocument only: the sheet name. Leave empty for the first.')),
                'skip_empty' => Field::advanced(Field::boolean('Skip empty rows', null, true)),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'rows' => ['title' => 'Rows', 'description' => 'One object per row, keyed by the headings.'],
                'headers' => ['title' => 'Headings', 'description' => 'The column names, in order.'],
                'row_count' => ['title' => 'Row count', 'description' => 'How many rows were read.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $skipEmpty = (bool) ($config['skip_empty'] ?? true);
        $table = filled($config['text'] ?? null) ? $this->csv(Cast::string($config['text']), Cast::string($config['delimiter'] ?? 'auto'), $skipEmpty) : $this->fromFile($config, $skipEmpty);

        if ($table === []) {
            return ['rows' => [], 'headers' => [], 'row_count' => 0];
        }

        if ($skipEmpty) {
            $table = array_values(array_filter($table, fn (array $row): bool => ! $this->isBlank($row)));
        }

        $width = max(array_map(count(...), $table ?: [[]]));

        if ($width > self::MAX_COLUMNS) {
            throw new InvalidArgumentException('The file has more than '.self::MAX_COLUMNS.' columns. Remove the ones you do not need.');
        }

        $hasHeader = (bool) ($config['has_header'] ?? true);
        $headers = $hasHeader ? $this->headers(array_pad(array_slice(array_shift($table) ?? [], 0, $width), $width, '')) : array_map(fn (int $i): string => 'column_'.($i + 1), range(0, max(0, $width - 1)));

        if (count($table) > self::MAX_ROWS) {
            throw new InvalidArgumentException('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it up.');
        }

        $rows = array_map(fn (array $row): array => array_combine($headers, array_map(fn (mixed $cell): mixed => is_string($cell) ? trim($cell) : $cell, array_pad(array_slice($row, 0, $width), $width, ''))), $table);

        return ['rows' => $rows, 'headers' => $headers, 'row_count' => count($rows)];
    }

    /**
     * @return list<list<mixed>>
     */
    private function csv(string $text, string $delimiter, bool $skipEmpty): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        if (strlen($text) > FilePayload::MAX_BYTES) {
            throw new InvalidArgumentException('The CSV is too large to read.');
        }

        if ($delimiter === 'auto' || $delimiter === '') {
            $delimiter = $this->detect($text);
        }

        $stream = fopen('php://temp', 'r+') ?: throw new RuntimeException('Could not open a buffer to read the CSV.');
        fwrite($stream, $text);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($skipEmpty && $this->isBlank($row)) {
                continue;
            }

            $rows[] = $row;

            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }

        fclose($stream);

        return $rows;
    }

    /**
     * Pick the separator that splits the first records into the most consistent columns.
     */
    private function detect(string $text): string
    {
        $best = ',';
        $bestScore = [0, 0];

        foreach ([',', ';', "\t", '|'] as $candidate) {
            $score = $this->separatorScore($text, $candidate);

            if ($score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Score a separator by how many sample records match the heading's field count.
     *
     * @return array{int, int}
     */
    private function separatorScore(string $text, string $candidate): array
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [0, 0];
        }

        fwrite($stream, substr($text, 0, 16384));
        rewind($stream);

        $counts = [];

        while (count($counts) < 5 && ($row = fgetcsv($stream, 0, $candidate, '"', '')) !== false) {
            if (! $this->isBlank($row)) {
                $counts[] = count($row);
            }
        }

        fclose($stream);

        if ($counts === [] || $counts[0] < 2) {
            return [0, 0];
        }

        return [count(array_filter($counts, fn (int $count): bool => $count === $counts[0])), $counts[0]];
    }

    /**
     * Determine if every cell in the row is empty.
     *
     * @param  array<int, mixed>  $row
     */
    private function isBlank(array $row): bool
    {
        return array_all($row, fn (mixed $cell): bool => trim(Cast::string($cell)) === '');
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @return list<list<mixed>>
     */
    private function fromFile(array $config, bool $skipEmpty): array
    {
        $file = FilePayload::read($config);

        if (! in_array($file['mime_type'], self::SPREADSHEET_TYPES, true)) {
            return $this->csv($file['content'], Cast::string($config['delimiter'] ?? 'auto'), $skipEmpty);
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sheet-'.bin2hex(random_bytes(16));
        file_put_contents($path, $file['content']);

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
            $sheet = filled($config['sheet'] ?? null) ? $spreadsheet->getSheetByName(trim(Cast::string($config['sheet']))) : $spreadsheet->getSheet(0);

            if (! $sheet instanceof Worksheet) {
                throw new InvalidArgumentException('There is no sheet called “'.trim(Cast::string($config['sheet'])).'” in that file.');
            }

            return array_map(array_values(...), array_values($sheet->toArray(null, true, false, false)));
        } catch (ReaderException $exception) {
            throw new InvalidArgumentException('That file could not be read as a spreadsheet: '.$exception->getMessage(), $exception->getCode(), $exception);
        } finally {
            File::delete($path);
        }
    }

    /**
     * Headings made usable as keys: trimmed, blanks named, repeats numbered.
     *
     * @param  list<mixed>  $cells
     *
     * @return list<string>
     */
    private function headers(array $cells): array
    {
        $names = array_map(fn (mixed $cell): string => trim(Cast::string($cell)), $cells);
        $reserved = array_flip(array_filter($names, fn (string $name): bool => $name !== ''));
        $taken = [];
        $headers = [];

        foreach (array_values($names) as $index => $name) {
            $base = $name === '' ? 'column_'.($index + 1) : $name;
            $candidate = $base;
            $suffix = 2;

            while (isset($taken[$candidate]) || ($candidate !== $base || $name === '') && isset($reserved[$candidate])) {
                $candidate = "{$base}_{$suffix}";
                $suffix++;
            }

            $taken[$candidate] = true;
            $headers[] = $candidate;
        }

        return $headers;
    }
}
