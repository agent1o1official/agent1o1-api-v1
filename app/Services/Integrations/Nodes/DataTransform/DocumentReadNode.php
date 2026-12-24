<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Web\HtmlDocument;
use App\Services\Integrations\Web\XPath;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ZipArchive;

/**
 * Reads the text out of a document so later steps can summarise, search or
 * extract from it: Word (.docx), OpenDocument text (.odt), PowerPoint (.pptx),
 * HTML, and plain text such as .txt, .md, .csv or .json.
 *
 * Headings, list items and table rows are kept as light Markdown (`#`, `-`,
 * `|`), so a model reading the text still sees the document's shape.
 *
 * Nothing in the file is run or fetched: the Office formats are read straight
 * from their XML with entity loading and network access off, each part's
 * unpacked size is checked before it is read (a zip bomb stops there), and
 * PDFs and scans are left to "AI Read File", which can see them.
 */
#[AsNode(type: 'document_read', category: 'data-transform', icon: 'txt-01')]
class DocumentReadNode extends PureDataNode
{
    /**
     * The most text handed on; the rest is cut and `truncated` says so.
     */
    private const int MAX_CHARACTERS = 500000;

    /**
     * The biggest unpacked XML part read from an Office file.
     */
    private const int MAX_PART_BYTES = 50 * 1024 * 1024;

    private const int MAX_SLIDES = 500;

    private const string WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const string DRAWING_NS = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const string ODF_TEXT_NS = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

    private const string ODF_TABLE_NS = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';

    private const array FORMATS = [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'text/html' => 'html',
        'application/xhtml+xml' => 'html',
    ];

    private const array EXTENSIONS = [
        'docx' => 'docx', 'odt' => 'odt', 'pptx' => 'pptx', 'html' => 'html', 'htm' => 'html',
        'txt' => 'text', 'md' => 'text', 'markdown' => 'text', 'csv' => 'text', 'tsv' => 'text', 'json' => 'text', 'xml' => 'text', 'log' => 'text',
    ];

    public function name(): string
    {
        return 'Read Document';
    }

    public function description(): string
    {
        return 'Pulls the text out of a Word, OpenDocument, PowerPoint, HTML or text file, keeping headings, lists and tables, for later steps to use.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...FilePayload::inputFields('Document'),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['title' => 'Text', 'description' => 'The document’s text, with headings, lists and tables kept as light Markdown.'],
                'title' => ['title' => 'Title', 'description' => 'The title saved in the document, or its first heading. Empty when it has neither.'],
                'format' => ['title' => 'Format', 'description' => 'What the file was read as: docx, odt, pptx, html or text.'],
                'word_count' => ['title' => 'Word count', 'description' => 'How many words the text has.'],
                'character_count' => ['title' => 'Character count', 'description' => 'How many characters the text has.'],
                'truncated' => ['title' => 'Cut short', 'description' => 'True when the document was longer than '.number_format(self::MAX_CHARACTERS).' characters and the rest was left out.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $file = FilePayload::read($config);
        $format = $this->formatOf($file['mime_type'], $file['filename'], $file['content']);

        [$text, $title] = match ($format) {
            'docx' => $this->docx($file['content']),
            'odt' => $this->odt($file['content']),
            'pptx' => $this->pptx($file['content']),
            'html' => $this->html($file['content']),
            default => [$this->plain($file['content']), ''],
        };

        $text = trim(Cast::string(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $text))));
        $truncated = mb_strlen($text) > self::MAX_CHARACTERS;

        if ($truncated) {
            $text = mb_substr($text, 0, self::MAX_CHARACTERS);
        }

        if ($title === '' && preg_match('/^#{1,6} (.+)$/m', $text, $heading) === 1) {
            $title = trim($heading[1]);
        }

        return [
            'text' => $text,
            'title' => $title,
            'format' => $format,
            // Words only: the Markdown marks (#, -, |) aren't counted.
            'word_count' => preg_match_all("/[\\p{L}\\p{N}]+(?:['’.-][\\p{L}\\p{N}]+)*/u", $text),
            'character_count' => mb_strlen($text),
            'truncated' => $truncated,
        ];
    }

    /**
     * What to read the file as: its type, else its extension, else text when
     * it is valid UTF-8. A PDF, an image or other binary is refused with
     * where to go instead.
     */
    private function formatOf(string $mimeType, string $filename, string $content): string
    {
        $mimeType = strtolower($mimeType);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if ($mimeType === 'application/pdf' || $extension === 'pdf' || str_starts_with($content, '%PDF-')) {
            throw new InvalidArgumentException('This step reads Word, OpenDocument, PowerPoint, HTML and text files. For a PDF or a scan, use “AI Read File” with “Transcribe the text”.');
        }

        if (isset(self::FORMATS[$mimeType])) {
            return self::FORMATS[$mimeType];
        }

        if (isset(self::EXTENSIONS[$extension])) {
            return self::EXTENSIONS[$extension];
        }

        if (in_array($mimeType, ['application/zip', 'application/octet-stream'], true) && str_starts_with($content, "PK\x03\x04")) {
            return $this->officeFormatOf($content)
                ?? throw new InvalidArgumentException('That zip file is not a Word, OpenDocument or PowerPoint document.');
        }

        if (str_starts_with($mimeType, 'text/') || in_array($mimeType, ['application/json', 'application/xml'], true) || mb_check_encoding($content, 'UTF-8')) {
            return 'text';
        }

        throw new InvalidArgumentException("This step reads Word, OpenDocument, PowerPoint, HTML and text files, not {$mimeType}. For an image or a scan, use “AI Read File”.");
    }

    /**
     * Tells the Office formats apart by the parts inside the zip, for a file
     * given without a usable type or name.
     */
    private function officeFormatOf(string $content): ?string
    {
        return $this->withZip($content, fn (ZipArchive $zip): ?string => match (true) {
            $zip->locateName('word/document.xml') !== false => 'docx',
            $zip->locateName('ppt/presentation.xml') !== false => 'pptx',
            $zip->getFromName('mimetype') === 'application/vnd.oasis.opendocument.text' => 'odt',
            default => null,
        });
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function docx(string $content): array
    {
        return $this->withZip($content, function (ZipArchive $zip): array {
            $document = $this->xml($zip, 'word/document.xml');
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', self::WORD_NS);

            $lines = [];
            $body = XPath::first($xpath, '/w:document/w:body');

            foreach ($body->childNodes ?? [] as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                if ($node->localName === 'p') {
                    $lines[] = $this->wordParagraph($node, $xpath);
                } elseif ($node->localName === 'tbl') {
                    $lines[] = $this->wordTable($node, $xpath);
                }
            }

            return [implode("\n\n", array_filter($lines, fn (string $line): bool => trim($line) !== '')), $this->coreTitle($zip)];
        });
    }

    private function wordParagraph(DOMElement $paragraph, DOMXPath $xpath): string
    {
        $text = '';

        foreach (XPath::elements($xpath, './/w:t | .//w:tab | .//w:br | .//w:cr', $paragraph) as $node) {
            $text .= match ($node->localName) {
                't' => $node->textContent,
                'tab' => "\t",
                default => "\n",
            };
        }

        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $style = Cast::string($xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph));

        if (preg_match('/^(?:heading|berschrift|titre|titolo)\s*([1-6])$/i', $style, $level) === 1) {
            return str_repeat('#', Cast::int($level[1])).' '.$text;
        }

        if (strcasecmp($style, 'Title') === 0) {
            return '# '.$text;
        }

        $numbering = $xpath->query('w:pPr/w:numPr', $paragraph);

        if ($numbering !== false && $numbering->length > 0) {
            $depth = Cast::int($xpath->evaluate('number(w:pPr/w:numPr/w:ilvl/@w:val)', $paragraph));

            return str_repeat('  ', max(0, min(8, $depth))).'- '.$text;
        }

        return $text;
    }

    private function wordTable(DOMElement $table, DOMXPath $xpath): string
    {
        $rows = [];

        foreach (XPath::elements($xpath, 'w:tr', $table) as $row) {
            $cells = [];

            foreach (XPath::elements($xpath, 'w:tc', $row) as $cell) {
                $paragraphs = [];

                foreach (XPath::elements($xpath, './/w:p', $cell) as $paragraph) {
                    $paragraphs[] = trim(implode('', array_map(fn (DOMNode $node): string => $node->textContent, XPath::elements($xpath, './/w:t', $paragraph))));
                }

                $cells[] = $this->cell(implode(' ', array_filter($paragraphs)));
            }

            $rows[] = $cells;
        }

        return $this->markdownTable($rows);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function odt(string $content): array
    {
        return $this->withZip($content, function (ZipArchive $zip): array {
            $document = $this->xml($zip, 'content.xml');
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('text', self::ODF_TEXT_NS);
            $xpath->registerNamespace('table', self::ODF_TABLE_NS);
            $xpath->registerNamespace('office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0');

            $body = XPath::first($xpath, '//office:body/office:text');
            $lines = [];

            foreach ($body->childNodes ?? [] as $node) {
                if ($node instanceof DOMElement) {
                    array_push($lines, ...$this->odtBlock($node, $xpath, 0));
                }
            }

            $meta = $zip->getFromName('meta.xml');
            $title = is_string($meta) && preg_match('#<dc:title>(.*?)</dc:title>#s', $meta, $match) === 1 ? html_entity_decode(trim($match[1]), ENT_QUOTES | ENT_XML1) : '';

            return [implode("\n\n", array_filter($lines, fn (string $line): bool => trim($line) !== '')), $title];
        });
    }

    /**
     * @return list<string>
     */
    private function odtBlock(DOMElement $node, DOMXPath $xpath, int $depth): array
    {
        return match ($node->localName) {
            'h' => [str_repeat('#', max(1, min(6, Cast::int($node->getAttributeNS(self::ODF_TEXT_NS, 'outline-level') ?: 1)))).' '.$this->odtText($node)],
            'p' => [$this->odtText($node)],
            'list' => $this->odtList($node, $xpath, $depth),
            'table' => [$this->markdownTable(array_map(
                fn (DOMNode $row): array => array_map(fn (DOMNode $cell): string => $this->cell($this->odtText($cell)), XPath::elements($xpath, 'table:table-cell', $row)),
                XPath::elements($xpath, './/table:table-row', $node),
            ))],
            'section' => array_merge([], ...array_map(fn (DOMNode $child): array => $child instanceof DOMElement ? $this->odtBlock($child, $xpath, $depth) : [], iterator_to_array($node->childNodes))),
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function odtList(DOMElement $list, DOMXPath $xpath, int $depth): array
    {
        $lines = [];

        foreach (XPath::elements($xpath, 'text:list-item', $list) as $item) {
            foreach ($item->childNodes as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }

                if ($child->localName === 'list') {
                    array_push($lines, ...$this->odtList($child, $xpath, $depth + 1));
                } else {
                    $text = $this->odtText($child);

                    if ($text !== '') {
                        $lines[] = str_repeat('  ', min(8, $depth)).'- '.$text;
                    }
                }
            }
        }

        return [implode("\n", $lines)];
    }

    /**
     * An ODF element's text, with its spacing elements turned into spaces,
     * tabs and line breaks.
     */
    private function odtText(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $text .= $child->textContent;

                continue;
            }

            $text .= match ($child->localName) {
                's' => str_repeat(' ', max(1, Cast::int($child instanceof DOMElement ? $child->getAttributeNS(self::ODF_TEXT_NS, 'c') : 1))),
                'tab' => "\t",
                'line-break' => "\n",
                'note' => '',
                default => $this->odtText($child),
            };
        }

        return trim($text);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function pptx(string $content): array
    {
        return $this->withZip($content, function (ZipArchive $zip): array {
            $slides = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = Cast::string($zip->getNameIndex($index));

                if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $match) === 1) {
                    $slides[Cast::int($match[1])] = $name;
                }
            }

            ksort($slides);
            $slides = array_slice($slides, 0, self::MAX_SLIDES, true);
            $sections = [];

            foreach ($slides as $number => $part) {
                $xpath = new DOMXPath($this->xml($zip, $part));
                $xpath->registerNamespace('a', self::DRAWING_NS);

                $paragraphs = [];

                foreach (XPath::elements($xpath, '//a:p') as $paragraph) {
                    $text = trim(implode('', array_map(fn (DOMNode $node): string => $node->localName === 'br' ? "\n" : $node->textContent, XPath::elements($xpath, './/a:t | .//a:br', $paragraph))));

                    if ($text !== '') {
                        $paragraphs[] = $text;
                    }
                }

                $sections[] = "## Slide {$number}".($paragraphs !== [] ? "\n\n".implode("\n", $paragraphs) : '');
            }

            return [implode("\n\n", $sections), $this->coreTitle($zip)];
        });
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function html(string $content): array
    {
        $document = HtmlDocument::parse($content);

        return [$document->markdown(mainContentOnly: false), $document->title()];
    }

    private function plain(string $content): string
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return $content;
    }

    /**
     * The title in an Office file's document properties.
     */
    private function coreTitle(ZipArchive $zip): string
    {
        $core = $zip->getFromName('docProps/core.xml');

        return is_string($core) && strlen($core) <= self::MAX_PART_BYTES && preg_match('#<dc:title>(.*?)</dc:title>#s', $core, $match) === 1
            ? html_entity_decode(trim($match[1]), ENT_QUOTES | ENT_XML1)
            : '';
    }

    /**
     * Opens the file as a zip for `$read`, removing the temporary copy after.
     *
     * @template T
     *
     * @param  callable(ZipArchive): T  $read
     *
     * @return T
     */
    private function withZip(string $content, callable $read): mixed
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'doc-'.bin2hex(random_bytes(16));
        file_put_contents($path, $content);
        $zip = new ZipArchive;

        try {
            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                throw new InvalidArgumentException('That file is damaged or is not the document type it says it is.');
            }

            try {
                return $read($zip);
            } finally {
                $zip->close();
            }
        } finally {
            File::delete($path);
        }
    }

    /**
     * One XML part of an Office file, parsed with entity loading and network
     * access off, after checking its unpacked size.
     */
    private function xml(ZipArchive $zip, string $name): DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            throw new InvalidArgumentException('That file is damaged or is not the document type it says it is.');
        }

        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new InvalidArgumentException('That document is too large to read.');
        }

        $xml = $zip->getFromName($name);
        $document = new DOMDocument;

        if (! is_string($xml) || ! @$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new InvalidArgumentException('That file is damaged or is not the document type it says it is.');
        }

        return $document;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function markdownTable(array $rows): string
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => implode('', $row) !== ''));

        if ($rows === []) {
            return '';
        }

        $width = max(array_map(count(...), $rows));
        $line = fn (array $cells): string => '| '.implode(' | ', Cast::strings(array_pad($cells, $width, ''))).' |';
        $lines = [$line($rows[0]), '| '.implode(' | ', array_fill(0, $width, '---')).' |'];

        foreach (array_slice($rows, 1) as $row) {
            $lines[] = $line($row);
        }

        return implode("\n", $lines);
    }

    private function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], trim($text));
    }
}
