<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

use App\Services\Integrations\Nodes\Cast;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Html;

/**
 * Turns content a model can write as text into real binary documents, so an
 * agent can hand over a PDF, spreadsheet or Word file instead of trying to
 * emit the bytes itself: see `ExportArtifactTool`.
 *
 * - `pdf`: Markdown, or a full HTML document, rendered by Dompdf with PHP
 *   disabled and only inline `data:` resources allowed, so model-written HTML
 *   can't fetch anything remote or read local files.
 * - `xlsx`: CSV, or JSON `{"sheets": [{"name": "...", "rows": [[...], ...]}]}`
 *   (a bare list of rows is one sheet). A value that starts with `=` stays
 *   text rather than becoming a live formula.
 * - `docx`: Markdown. Raw HTML in it is stripped, not passed through.
 * - `pptx`: Markdown, with slides separated by `---`: see `SlideDeck`.
 */
class DocumentRenderer
{
    public const array FORMATS = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public function render(string $format, string $content): string
    {
        return match ($format) {
            'pdf' => $this->pdf($content),
            'xlsx' => $this->xlsx($content),
            'docx' => $this->docx($content),
            'pptx' => new SlideDeck()->render($content),
            default => throw new InvalidArgumentException("Unsupported format [{$format}]."),
        };
    }

    public function pdf(string $content): string
    {
        $html = $this->looksLikeHtml($content)
            ? $content
            : $this->page($this->markdown($content, allowHtml: true));

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        // Inline `data:` images only. Dompdf reads `file://` (and bare paths)
        // anywhere under its chroot, so model-written HTML could otherwise
        // embed other files from this server, such as uploads still in the
        // temp directory.
        $options->setAllowedProtocols(['data://']);
        $options->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return Cast::string($dompdf->output());
    }

    public function xlsx(string $content): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ($this->sheets($content) as $index => $sheet) {
            $worksheet = $spreadsheet->createSheet($index);
            $worksheet->setTitle($this->sheetTitle($sheet['name'] ?? '', $index));
            $this->fill($worksheet, $sheet['rows']);

            if ($sheet['rows'] !== []) {
                $worksheet->getStyle('1:1')->getFont()->setBold(true);
            }

            foreach ($worksheet->getColumnIterator() as $column) {
                $worksheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $this->capture(fn (string $path) => new Xlsx($spreadsheet)->save($path));
    }

    /**
     * Like `fromArray()`, except a string starting with `=` is stored as
     * text. Otherwise model-written content (which may echo a fetched web
     * page) could plant formulas such as `=WEBSERVICE(...)` or `=HYPERLINK(...)`
     * that run when the file is opened.
     *
     * @param  list<list<mixed>>  $rows
     */
    private function fill(Worksheet $worksheet, array $rows): void
    {
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                if ($value === null) {
                    continue;
                }

                $cell = $worksheet->getCell([$columnIndex + 1, $rowIndex + 1]);

                is_string($value) && str_starts_with($value, '=')
                    ? $cell->setValueExplicit($value, DataType::TYPE_STRING)
                    : $cell->setValue(is_array($value) ? json_encode($value) : $value);
            }
        }
    }

    public function docx(string $content): string
    {
        // PhpWord writes text into the XML as it is, so a plain "&" or "<" would otherwise make a file Word can't open.
        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord;
        Html::addHtml($word->addSection(), $this->withoutCheckboxInputs($this->withoutLinkedImages($this->markdown($content, allowHtml: false))));

        return $this->capture(fn (string $path) => WordIOFactory::createWriter($word, 'Word2007')->save($path));
    }

    /**
     * PhpWord fetches an image's address or reads it from disk, so only inline
     * `data:` images stay; any other becomes its description.
     */
    private function withoutLinkedImages(string $html): string
    {
        return Cast::string(preg_replace_callback(
            '/<img\b[^>]*>/i',
            fn (array $match): string => preg_match('/\ssrc="data:image\//i', $match[0]) === 1
                ? $match[0]
                : (preg_match('/\salt="([^"]*)"/i', $match[0], $alt) === 1 ? $alt[1] : ''),
            $html,
        ));
    }

    /**
     * Markdown task lists (`- [ ]`) come out as `<input type="checkbox">`,
     * which PhpWord's HTML reader can't parse and fails the whole export on.
     * They become ballot-box characters instead.
     */
    private function withoutCheckboxInputs(string $html): string
    {
        return Cast::string(preg_replace_callback(
            '/<input\b[^>]*\btype="checkbox"[^>]*>/i',
            fn (array $match): string => preg_match('/\bchecked\b/i', $match[0]) ? '☑' : '☐',
            $html,
        ));
    }

    /**
     * @return list<array{name?: string, rows: list<list<mixed>>}>
     */
    private function sheets(string $content): array
    {
        $json = json_decode($content, true);

        if (is_array($json)) {
            if (isset($json['sheets']) && is_array($json['sheets'])) {
                return array_map(fn (mixed $sheet): array => [
                    'name' => Cast::string(data_get($sheet, 'name', '')),
                    'rows' => $this->rows(data_get($sheet, 'rows', [])),
                ], array_values($json['sheets']));
            }

            if (array_is_list($json)) {
                return [['rows' => $this->rows($json)]];
            }
        }

        $rows = array_map(
            fn (string $line): array => str_getcsv($line, escape: ''),
            preg_split('/\r\n|\n|\r/', trim($content)) ?: [],
        );

        return [['rows' => $rows]];
    }

    /**
     * @return list<list<mixed>>
     */
    private function rows(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        // A list of objects becomes a header row plus one row per object.
        if ($rows !== [] && is_array($rows[0] ?? null) && ! array_is_list($rows[0])) {
            $headers = array_keys($rows[0]);

            return [$headers, ...array_values(array_map(fn (mixed $row): array => array_map(fn (int|string $key): mixed => is_array($row) ? ($row[$key] ?? null) : null, $headers), $rows))];
        }

        return array_values(array_map(fn (mixed $row): array => is_array($row) ? array_values($row) : [$row], $rows));
    }

    private function sheetTitle(string $name, int $index): string
    {
        $title = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));

        return mb_substr($title !== '' ? $title : 'Sheet'.($index + 1), 0, 31);
    }

    private function markdown(string $content, bool $allowHtml): string
    {
        return new GithubFlavoredMarkdownConverter([
            'html_input' => $allowHtml ? 'allow' : 'strip',
            'allow_unsafe_links' => false,
        ])->convert($content)->getContent();
    }

    private function looksLikeHtml(string $content): bool
    {
        return (bool) preg_match('/^\s*(<!doctype html|<html[\s>])/i', $content);
    }

    private function page(string $body): string
    {
        return '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:"DejaVu Sans",sans-serif;font-size:11pt;line-height:1.5;color:#1f2937}'
            .'h1{font-size:20pt}h2{font-size:15pt}h3{font-size:12.5pt}'
            .'table{border-collapse:collapse;width:100%;margin:8pt 0}th,td{border:1px solid #d1d5db;padding:4pt 6pt;text-align:left}th{background:#f3f4f6}'
            .'code{font-family:"DejaVu Sans Mono",monospace;background:#f3f4f6;padding:1pt 3pt}pre{background:#f3f4f6;padding:6pt}'
            .'</style></head><body>'.$body.'</body></html>';
    }

    /**
     * The writers only save to a path; this hands back the bytes instead.
     */
    private function capture(callable $write): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'artifact-'.bin2hex(random_bytes(16));

        try {
            $write($path);

            return Cast::string(file_get_contents($path));
        } finally {
            File::delete($path);
        }
    }
}
