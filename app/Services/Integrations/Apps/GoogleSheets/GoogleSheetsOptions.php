<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSheets;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\Concerns\ListsDriveFiles;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * Spreadsheets (via Drive), and one spreadsheet's tabs.
 */
class GoogleSheetsOptions extends HttpOptionsSource
{
    use ListsDriveFiles;

    private const string SPREADSHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets';

    private const string SPREADSHEET_MIME_TYPE = 'application/vnd.google-apps.spreadsheet';

    public function sources(): array
    {
        return ['google_sheets.spreadsheets', 'google_sheets.sheets'];
    }

    protected function appName(): string
    {
        return 'Google Sheets';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $source === 'google_sheets.sheets'
            ? $this->sheets($query)
            : $this->driveFiles($query, self::SPREADSHEET_MIME_TYPE);
    }

    /**
     * The chosen spreadsheet's tabs, in tab order. Each value is the tab name
     * as an A1 range covering the whole sheet, so picking one is a complete
     * `range` on its own.
     */
    private function sheets(NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->getJson($query, self::SPREADSHEETS_URL.'/'.rawurlencode(Cast::string($query->configString('spreadsheet_id'))), [
            'fields' => 'sheets.properties(sheetId,title,index,gridProperties(rowCount,columnCount))',
        ]);

        $options = collect(Cast::rows($body['sheets'] ?? []))
            ->pluck('properties')
            ->filter(fn (mixed $sheet): bool => is_array($sheet) && isset($sheet['title']) && $query->matches(Cast::string($sheet['title'])))
            ->sortBy(fn (array $sheet): int => Cast::int($sheet['index'] ?? 0))
            ->map(fn (array $sheet): NodeOption => new NodeOption(
                self::a1SheetName(Cast::string($sheet['title'])),
                Cast::string($sheet['title']),
                data_get($sheet, 'gridProperties.rowCount') !== null && data_get($sheet, 'gridProperties.columnCount') !== null
                    ? Cast::string(data_get($sheet, 'gridProperties.rowCount')).' rows × '.Cast::string(data_get($sheet, 'gridProperties.columnCount')).' columns'
                    : null,
            ));

        return new NodeOptionsPage($options);
    }

    /**
     * A tab name as Sheets reads it in a range: bare when it's a plain word,
     * otherwise quoted with any `'` doubled, including names that would
     * read as a cell reference (`'AB12'`, `'R1C1'`).
     */
    public static function a1SheetName(string $title): string
    {
        $isPlainWord = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $title) === 1;
        $looksLikeCell = preg_match('/^([A-Za-z]{1,3}\d+|R\d*C\d*)$/i', $title) === 1;

        return $isPlainWord && ! $looksLikeCell ? $title : "'".str_replace("'", "''", $title)."'";
    }
}
