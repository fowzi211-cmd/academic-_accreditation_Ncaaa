<?php

declare(strict_types=1);

namespace QualitySystem\Support;

use RuntimeException;
use ZipArchive;

/** Minimal Word (.docx) writer with right-to-left support. */
final class WordDocument
{
    private const NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    /** Numbers such as 8/1447 and Latin phrases keep their own order inside Arabic text. */
    private const LEFT_TO_RIGHT = "~(\\d+(?:[/.:-]\\d+)*(?![A-Za-z])|[A-Za-z][A-Za-z0-9]*(?:[ ,&/.:'-]+[A-Za-z0-9]+)*)~u";
    private string $body = '';
    private int $numberedLists = 0;

    public function __construct(private readonly bool $rtl, private readonly string $title, private readonly string $header, private readonly string $pageLabel) {}

    public function paragraph(string $text, ?string $style = null, bool $bold = false): void
    {
        $this->body .= $this->p($text, $style !== null ? "<w:pStyle w:val=\"$style\"/>" : '', $bold);
    }

    public function heading(string $text, int $level = 1): void
    {
        $this->paragraph($text, 'Heading' . $level);
    }

    /** @param list<string> $items */
    public function items(array $items, bool $numbered): void
    {
        $id = $numbered ? 1 + ++$this->numberedLists : 1;
        foreach ($items as $item) $this->body .= $this->p($item, "<w:pStyle w:val=\"ListParagraph\"/><w:numPr><w:ilvl w:val=\"0\"/><w:numId w:val=\"$id\"/></w:numPr>");
    }

    /** @param list<list<string>> $rows headings are in the first row, or in the first column when $labelled */
    public function table(array $rows, bool $labelled = false): void
    {
        $columns = max(1, ...array_map('count', $rows));
        $width = intdiv(9638, $columns);
        $xml = '<w:tbl><w:tblPr>' . ($this->rtl ? '<w:bidiVisual/>' : '') . '<w:tblW w:w="' . $width * $columns . '" w:type="dxa"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) $xml .= "<w:$side w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"A6B0BA\"/>";
        $xml .= '</w:tblBorders><w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="60" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>' . str_repeat("<w:gridCol w:w=\"$width\"/>", $columns) . '</w:tblGrid>';
        foreach (array_values($rows) as $index => $row) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/>' . ($index === 0 && !$labelled ? '<w:tblHeader/>' : '') . '</w:trPr>';
            for ($c = 0; $c < $columns; $c++) {
                $head = $labelled ? $c === 0 : $index === 0;
                $xml .= "<w:tc><w:tcPr><w:tcW w:w=\"$width\" w:type=\"dxa\"/>" . ($head ? '<w:shd w:val="clear" w:color="auto" w:fill="E9EEF3"/>' : '') . '</w:tcPr>' . $this->p((string)($row[$c] ?? ''), '<w:pStyle w:val="TableText"/>' . ($index === 0 ? '<w:keepNext/>' : ''), $head) . '</w:tc>';
            }
            $xml .= '</w:tr>';
        }
        $this->body .= $xml . '</w:tbl>' . $this->p('', '<w:pStyle w:val="TableText"/>');
    }

    public function bytes(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'doc');
        $zip = new ZipArchive();
        if ($file === false || $zip->open($file, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the Word file.');
        foreach ($this->parts() as $name => $content) $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . $content);
        $zip->close();
        $bytes = (string)file_get_contents($file);
        unlink($file);
        return $bytes;
    }

    private function p(string $text, string $properties, bool $bold = false): string
    {
        $runs = '';
        foreach (preg_split('/\R/u', mb_scrub($text, 'UTF-8')) ?: [''] as $index => $line) {
            if ($index > 0) $runs .= '<w:r><w:br/></w:r>';
            foreach ($this->rtl ? preg_split(self::LEFT_TO_RIGHT, $line, -1, PREG_SPLIT_DELIM_CAPTURE) : ['', $line] as $part => $piece) {
                if ($piece === '') continue;
                $format = ($bold ? '<w:b/><w:bCs/>' : '') . ($part % 2 === 0 ? '<w:rtl/>' : '');
                $runs .= '<w:r>' . ($format !== '' ? "<w:rPr>$format</w:rPr>" : '') . '<w:t xml:space="preserve">' . self::escape($piece) . '</w:t></w:r>';
            }
        }
        return '<w:p><w:pPr>' . $properties . ($this->rtl ? '<w:bidi/>' : '') . '</w:pPr>' . $runs . '</w:p>';
    }

    private static function escape(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        return htmlspecialchars((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array<string,string> */
    private function parts(): array
    {
        $type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        $parts = ['styles', 'numbering', 'header1', 'footer1'];
        $overrides = $links = '';
        foreach ($parts as $i => $part) {
            $kind = rtrim($part, '1');
            $overrides .= "<Override PartName=\"/word/$part.xml\" ContentType=\"$type$kind+xml\"/>";
            $links .= '<Relationship Id="rId' . ($i + 1) . "\" Type=\"$rel$kind\" Target=\"$part.xml\"/>";
        }
        $style = static fn(string $id, string $name, string $p, string $r): string => "<w:style w:type=\"paragraph\" w:styleId=\"$id\"><w:name w:val=\"$name\"/><w:basedOn w:val=\"Normal\"/><w:qFormat/><w:pPr>$p</w:pPr><w:rPr>$r</w:rPr></w:style>";
        $size = static fn(int $half): string => "<w:sz w:val=\"$half\"/><w:szCs w:val=\"$half\"/>";
        $numbers = '';
        for ($n = 1; $n <= $this->numberedLists; $n++) $numbers .= '<w:num w:numId="' . ($n + 1) . '"><w:abstractNumId w:val="1"/><w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/></w:lvlOverride></w:num>';
        $level = static fn(int $id, string $format, string $text): string => "<w:abstractNum w:abstractNumId=\"$id\"><w:multiLevelType w:val=\"singleLevel\"/><w:lvl w:ilvl=\"0\"><w:start w:val=\"1\"/><w:numFmt w:val=\"$format\"/><w:lvlText w:val=\"$text\"/><w:lvlJc w:val=\"left\"/><w:pPr><w:ind w:left=\"567\" w:hanging=\"340\"/></w:pPr></w:lvl></w:abstractNum>";
        $bidi = $this->rtl ? '<w:bidi/>' : '';
        $rtl = $this->rtl ? '<w:rtl/>' : '';
        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="' . $type . 'document.main+xml"/>' . $overrides . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . 'officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
            'docProps/core.xml' => '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>' . self::escape($this->title) . '</dc:title></cp:coreProperties>',
            'word/_rels/document.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $links . '</Relationships>',
            'word/document.xml' => '<w:document ' . self::NS . '><w:body>' . $this->body . '<w:sectPr><w:headerReference w:type="default" r:id="rId3"/><w:footerReference w:type="default" r:id="rId4"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1418" w:right="1134" w:bottom="1134" w:left="1134" w:header="600" w:footer="500" w:gutter="0"/>' . $bidi . '</w:sectPr></w:body></w:document>',
            'word/styles.xml' => '<w:styles ' . self::NS . '><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:eastAsia="Arial" w:cs="Arial"/>' . $size(23) . '<w:lang w:val="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="300" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
                . $style('Title', 'Title', '<w:spacing w:before="240" w:after="60"/>', '<w:b/><w:bCs/><w:color w:val="12345C"/>' . $size(40))
                . $style('Heading1', 'heading 1', '<w:keepNext/><w:spacing w:before="320" w:after="100"/><w:outlineLvl w:val="0"/>', '<w:b/><w:bCs/><w:color w:val="12345C"/>' . $size(28))
                . $style('ListParagraph', 'List Paragraph', '<w:spacing w:after="60"/>', '')
                . $style('TableText', 'Table Text', '<w:spacing w:after="0" w:line="260" w:lineRule="auto"/>', $size(20))
                . $style('Small', 'Small Text', '<w:spacing w:after="0"/>', '<w:color w:val="55606B"/>' . $size(18)) . '</w:styles>',
            'word/numbering.xml' => '<w:numbering ' . self::NS . '>' . $level(0, 'bullet', '•') . $level(1, 'decimal', '%1.') . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num>' . $numbers . '</w:numbering>',
            'word/header1.xml' => '<w:hdr ' . self::NS . '>' . $this->p($this->header, '<w:pStyle w:val="Small"/>') . '</w:hdr>',
            'word/footer1.xml' => '<w:ftr ' . self::NS . '><w:p><w:pPr><w:pStyle w:val="Small"/>' . $bidi . '<w:jc w:val="center"/></w:pPr><w:r><w:rPr>' . $rtl . '</w:rPr><w:t xml:space="preserve">' . self::escape($this->pageLabel) . ' </w:t></w:r><w:fldSimple w:instr=" PAGE "><w:r><w:t>1</w:t></w:r></w:fldSimple></w:p></w:ftr>',
        ];
    }
}
