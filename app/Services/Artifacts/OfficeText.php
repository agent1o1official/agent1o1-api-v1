<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

use App\Data\Integrations\NodeContext;
use App\Models\Artifacts\Artifact;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\DataTransform\DocumentReadNode;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

/**
 * Read the text of a Word, PowerPoint, OpenDocument or Excel file, so a model can work with it.
 *
 * Formulas are never worked out: a cell shows the value the file was saved with.
 */
final readonly class OfficeText
{
    private const array DOCUMENTS = [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.text',
    ];

    private const array SHEETS = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => IOFactory::READER_XLSX,
        'application/vnd.ms-excel' => IOFactory::READER_XLS,
        'application/vnd.oasis.opendocument.spreadsheet' => IOFactory::READER_ODS,
    ];

    private const int MAX_CHARS = 120000;

    private const int MAX_UNPACKED_BYTES = 100 * 1024 * 1024;

    private const int MAX_ROWS = 3000;

    private const int MAX_COLUMNS = 60;

    public function __construct(private DocumentReadNode $documents) {}

    /** Determine whether it can read a kind of file. */
    public static function reads(string $mimeType): bool
    {
        return in_array($mimeType, self::DOCUMENTS, true) || isset(self::SHEETS[$mimeType]);
    }

    /** Get the file's text, or null when it can't be read. */
    public function of(Artifact $file): ?string
    {
        $bytes = (string) Storage::disk($file->disk)->get($file->path);

        try {
            $text = isset(self::SHEETS[$file->mime_type])
                ? $this->sheets($bytes, self::SHEETS[$file->mime_type])
                : Cast::string($this->documents->execute(new NodeContext($file->workspace_id, $file->created_by), ['file' => ['content_base64' => base64_encode($bytes), 'mime_type' => $file->mime_type, 'filename' => $file->filename]])['text'] ?? '');
        } catch (Throwable) {
            return null;
        }

        return trim($text) === '' ? null : Str::limit($text, self::MAX_CHARS, "\n[cut short: the file goes on]");
    }

    /** Get a workbook's sheets as tab-separated rows under their names. */
    private function sheets(string $bytes, string $reader): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sheet-'.bin2hex(random_bytes(16));
        file_put_contents($path, $bytes);

        try {
            if ($reader !== IOFactory::READER_XLS && ! $this->isSafeSize($path)) {
                return '';
            }

            $book = IOFactory::createReader($reader)->setReadEmptyCells(false)->load($path);
            $text = '';

            foreach ($book->getWorksheetIterator() as $sheet) {
                $text .= "# {$sheet->getTitle()}\n{$this->rows($sheet)}\n";

                if (mb_strlen($text) > self::MAX_CHARS) {
                    break;
                }
            }

            $book->disconnectWorksheets();

            return $text;
        } finally {
            File::delete($path);
        }
    }

    /** Get a sheet's rows, one per line. */
    private function rows(Worksheet $sheet): string
    {
        $lines = [];

        foreach ($sheet->getRowIterator(1, min(self::MAX_ROWS, max(1, $sheet->getHighestDataRow()))) as $row) {
            $cells = [];

            foreach ($row->getCellIterator() as $cell) {
                if (count($cells) >= self::MAX_COLUMNS) {
                    break;
                }

                $cells[] = $this->value($cell);
            }

            $line = rtrim(implode("\t", $cells));

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** Get a cell as it shows in the file. */
    private function value(Cell $cell): string
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        $shown = is_numeric($value) ? NumberFormat::toFormattedString($value, $cell->getStyle()->getNumberFormat()->getFormatCode() ?? NumberFormat::FORMAT_GENERAL) : Cast::string(is_object($value) ? $cell->getValueString() : $value);

        return trim(str_replace(["\t", "\r", "\n"], ' ', $shown));
    }

    /** Check a zipped file doesn't unpack to something enormous. */
    private function isSafeSize(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $total = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $total += $zip->statIndex($index)['size'] ?? 0;
        }

        $zip->close();

        return $total <= self::MAX_UNPACKED_BYTES;
    }
}
