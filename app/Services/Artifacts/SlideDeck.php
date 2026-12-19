<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Make a PowerPoint file from Markdown: slides are separated by a line with ---, or else start at each heading; a heading is the slide's title and the rest its text.
 */
final class SlideDeck
{
    private const string NS = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

    private const string REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const string TREE = '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';

    private const int MAX_SLIDES = 200;

    /** Get the file's bytes. */
    public function render(string $markdown): string
    {
        $slides = $this->slides($markdown);
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'deck-'.bin2hex(random_bytes(16));
        $zip = new ZipArchive;

        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The slides could not be written.');
            }

            foreach ([...$this->frame(count($slides)), ...$this->pages($slides)] as $name => $content) {
                $zip->addFromString($name, self::XML.$content);
            }

            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            File::delete($path);
        }
    }

    /**
     * Split the text into slides.
     *
     * @return non-empty-list<array{title: string, lines: list<array{text: string, level: int, bullet: bool}>}>
     */
    private function slides(string $markdown): array
    {
        $markdown = trim(str_replace(["\r\n", "\r"], "\n", $markdown));
        $parts = preg_match('/^\s*---+\s*$/m', $markdown) === 1 ? preg_split('/^\s*---+\s*$/m', $markdown) : preg_split('/^(?=#{1,2} )/m', $markdown);
        $slides = [];

        foreach (array_filter(array_map(trim(...), $parts ?: [$markdown]), filled(...)) as $part) {
            $title = '';
            $lines = [];

            foreach (explode("\n", $part) as $line) {
                if (trim($line) === '' || preg_match('/^\s*(?:```|\|?[\s:|-]+\|[\s:|-]*$)/', $line) === 1) {
                    continue;
                }

                if (preg_match('/^#{1,6} +(.+)$/', trim($line), $heading) === 1 && $title === '' && $lines === []) {
                    $title = $this->plain($heading[1]);

                    continue;
                }

                $lines[] = $this->line($line);
            }

            $slides[] = ['title' => $title, 'lines' => $lines];
        }

        return $slides === [] ? [['title' => '', 'lines' => []]] : array_slice($slides, 0, self::MAX_SLIDES);
    }

    /**
     * Read one line as a paragraph or a bullet at its depth.
     *
     * @return array{text: string, level: int, bullet: bool}
     */
    private function line(string $line): array
    {
        if (preg_match('/^(\s*)(?:[-*+]|\d+[.)]) +(.+)$/', $line, $item) === 1) {
            return ['text' => $this->plain($item[2]), 'level' => min(4, intdiv(strlen(str_replace("\t", '  ', $item[1])), 2)), 'bullet' => true];
        }

        $text = str_starts_with(trim($line), '|') ? implode('   ', array_map(trim(...), explode('|', trim(trim($line), '|')))) : (string) preg_replace('/^(?:#{1,6}|>) +/', '', trim($line));

        return ['text' => $this->plain($text), 'level' => 0, 'bullet' => false];
    }

    /** Take the Markdown marks out of a line, keeping a link's address. */
    private function plain(string $text): string
    {
        $text = (string) preg_replace('/!?\[([^\]]*)\]\(([^)\s]+)[^)]*\)/', '$1 ($2)', $text);

        return trim((string) preg_replace(['/(\*\*|__)(.+?)\1/', '/(?<![\w*])\*(?!\s)(.+?)\*(?![\w*])/', '/`([^`]+)`/'], ['$2', '$1', '$1'], $text));
    }

    /** Make text safe for XML. */
    private function escape(string $text): string
    {
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text)), ENT_XML1 | ENT_QUOTES);
    }

    /**
     * Get each slide with its link to the layout.
     *
     * @param  non-empty-list<array{title: string, lines: list<array{text: string, level: int, bullet: bool}>}>  $slides
     *
     * @return array<string, string>
     */
    private function pages(array $slides): array
    {
        $files = [];

        foreach ($slides as $index => $slide) {
            $number = $index + 1;
            $paragraphs = implode('', array_map(
                fn (array $line): string => '<a:p><a:pPr lvl="'.$line['level'].'"'.($line['bullet'] ? '/>' : ' marL="0" indent="0"><a:buNone/></a:pPr>').'<a:r><a:rPr lang="en-US"/><a:t>'.$this->escape($line['text']).'</a:t></a:r></a:p>',
                $slide['lines'],
            ));
            $files["ppt/slides/slide{$number}.xml"] = '<p:sld '.self::NS.'><p:cSld><p:spTree>'.self::TREE
                .$this->shape(2, 'Title', '<p:ph type="title"/>', '', '<a:p><a:r><a:rPr lang="en-US"/><a:t>'.$this->escape($slide['title']).'</a:t></a:r></a:p>')
                .$this->shape(3, 'Text', '<p:ph idx="1"/>', '', $paragraphs === '' ? '<a:p><a:endParaRPr lang="en-US"/></a:p>' : $paragraphs, fit: true)
                .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
            $files["ppt/slides/_rels/slide{$number}.xml.rels"] = $this->relations([['slideLayout', '../slideLayouts/slideLayout1.xml']]);
        }

        return $files;
    }

    /** Get one text box. */
    private function shape(int $id, string $name, string $placeholder, string $properties, string $paragraphs, bool $fit = false): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.'"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr>'.$placeholder.'</p:nvPr></p:nvSpPr><p:spPr>'.$properties.'</p:spPr><p:txBody><a:bodyPr>'.($fit ? '<a:normAutofit/>' : '').'</a:bodyPr><a:lstStyle/>'.$paragraphs.'</p:txBody></p:sp>';
    }

    /**
     * Get a relationships part; ids count up from rId1.
     *
     * @param  list<array{0: string, 1: string}>  $targets
     */
    private function relations(array $targets): string
    {
        $links = '';

        foreach ($targets as $index => [$type, $target]) {
            $links .= '<Relationship Id="rId'.($index + 1).'" Type="'.self::REL.'/'.$type.'" Target="'.$target.'"/>';
        }

        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$links.'</Relationships>';
    }

    /**
     * Get the parts every deck has: its list of slides, and one master, layout and theme.
     *
     * @return array<string, string>
     */
    private function frame(int $slides): array
    {
        $type = 'application/vnd.openxmlformats-officedocument.presentationml.';
        $numbers = range(1, $slides);
        $title = '<a:xfrm><a:off x="609600" y="457200"/><a:ext cx="10972800" cy="1066800"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom>';
        $body = '<a:xfrm><a:off x="609600" y="1676400"/><a:ext cx="10972800" cy="4572000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom>';
        $shapes = fn (string $titleBox, string $bodyBox): string => '<p:cSld>'.($titleBox === '' ? '' : '<p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg>').'<p:spTree>'.self::TREE
            .$this->shape(2, 'Title', '<p:ph type="title"/>', $titleBox, '<a:p><a:r><a:rPr lang="en-US"/><a:t>Title</a:t></a:r></a:p>')
            .$this->shape(3, 'Text', '<p:ph type="body" idx="1"/>', $bodyBox, '<a:p><a:r><a:rPr lang="en-US"/><a:t>Text</a:t></a:r></a:p>', fit: true).'</p:spTree></p:cSld>';
        $levels = implode('', array_map(fn (int $level): string => '<a:lvl'.$level.'pPr marL="'.(342900 + 342900 * ($level - 1)).'" indent="-342900"><a:spcBef><a:spcPts val="900"/></a:spcBef><a:buFont typeface="Arial"/><a:buChar char="•"/><a:defRPr sz="'.max(1400, 2200 - 200 * ($level - 1)).'"><a:solidFill><a:schemeClr val="tx1"/></a:solidFill><a:latin typeface="+mn-lt"/></a:defRPr></a:lvl'.$level.'pPr>', range(1, 5)));
        $color = fn (string $name, string $hex): string => "<a:{$name}><a:srgbClr val=\"{$hex}\"/></a:{$name}>";
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $font = '<a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/>';

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/ppt/presentation.xml" ContentType="'.$type.'presentation.main+xml"/><Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="'.$type.'slideMaster+xml"/><Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="'.$type.'slideLayout+xml"/><Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
                .implode('', array_map(fn (int $number): string => '<Override PartName="/ppt/slides/slide'.$number.'.xml" ContentType="'.$type.'slide+xml"/>', $numbers)).'</Types>',
            '_rels/.rels' => $this->relations([['officeDocument', 'ppt/presentation.xml']]),
            'ppt/presentation.xml' => '<p:presentation '.self::NS.'><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:sldIdLst>'
                .implode('', array_map(fn (int $number): string => '<p:sldId id="'.(255 + $number).'" r:id="rId'.($number + 2).'"/>', $numbers)).'</p:sldIdLst><p:sldSz cx="12192000" cy="6858000"/><p:notesSz cx="6858000" cy="9144000"/></p:presentation>',
            'ppt/_rels/presentation.xml.rels' => $this->relations([['slideMaster', 'slideMasters/slideMaster1.xml'], ['theme', 'theme/theme1.xml'], ...array_map(fn (int $number): array => ['slide', "slides/slide{$number}.xml"], $numbers)]),
            'ppt/slideMasters/slideMaster1.xml' => '<p:sldMaster '.self::NS.'>'.$shapes($title, $body).'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/><p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle><a:lvl1pPr algn="l"><a:buNone/><a:defRPr sz="3600" b="1"><a:solidFill><a:schemeClr val="tx2"/></a:solidFill><a:latin typeface="+mj-lt"/></a:defRPr></a:lvl1pPr></p:titleStyle><p:bodyStyle>'.$levels.'</p:bodyStyle><p:otherStyle/></p:txStyles></p:sldMaster>',
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => $this->relations([['slideLayout', '../slideLayouts/slideLayout1.xml'], ['theme', '../theme/theme1.xml']]),
            'ppt/slideLayouts/slideLayout1.xml' => '<p:sldLayout '.self::NS.' type="obj" preserve="1">'.$shapes('', '').'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>',
            'ppt/slideLayouts/_rels/slideLayout1.xml.rels' => $this->relations([['slideMaster', '../slideMasters/slideMaster1.xml']]),
            'ppt/theme/theme1.xml' => '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Deck"><a:themeElements><a:clrScheme name="Deck">'
                .$color('dk1', '1F2937').$color('lt1', 'FFFFFF').$color('dk2', '111827').$color('lt2', 'F3F4F6').$color('accent1', '2563EB').$color('accent2', '059669').$color('accent3', 'D97706').$color('accent4', 'DC2626').$color('accent5', '7C3AED').$color('accent6', '0891B2').$color('hlink', '2563EB').$color('folHlink', '7C3AED')
                .'</a:clrScheme><a:fontScheme name="Deck"><a:majorFont>'.$font.'</a:majorFont><a:minorFont>'.$font.'</a:minorFont></a:fontScheme><a:fmtScheme name="Deck"><a:fillStyleLst>'.str_repeat($fill, 3).'</a:fillStyleLst><a:lnStyleLst>'.str_repeat('<a:ln w="9525">'.$fill.'</a:ln>', 3).'</a:lnStyleLst><a:effectStyleLst>'.str_repeat('<a:effectStyle><a:effectLst/></a:effectStyle>', 3).'</a:effectStyleLst><a:bgFillStyleLst>'.str_repeat($fill, 3).'</a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>',
        ];
    }
}
