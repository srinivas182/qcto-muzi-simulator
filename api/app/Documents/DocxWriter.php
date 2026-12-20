<?php

declare(strict_types=1);

namespace App\Documents;

use RuntimeException;
use ZipArchive;

/**
 * U7-1a: writes a plain Word file (title, headings, "Label: {{field}}" lines and notes). Used for the starter
 * templates; the official forms HQ uploads replace them. Kept tiny on purpose: no styles beyond bold and size.
 * SF-4a-4: also paragraphs, tables (bold shaded first row, highlighted rows, column widths in twentieths of a point)
 * and a footer line on every page (the locked "Developed and Maintained by" line).
 * OB-3 (20 Dec 2026): the starters are laid out as a proper form: a shaded band per section, label/value tables,
 * a signature table, Calibri throughout, and room at the top of each page for the academy's letterhead, which is
 * printed over it when the document is made (App\Documents\DocumentFiller::stamp).
 */
final class DocxWriter
{
    /**
     * @param  list<array{type: 'title'|'heading'|'field'|'note'|'para'|'table'|'section'|'fields'|'signs', text?: string, key?: string, rows?: list<list<string>>, widths?: list<int>, highlight?: list<int>, fields?: list<array{0: string, 1: string}>, signs?: list<string>}>  $blocks
     * @param  int  $top  top margin in twentieths of a point (starters leave about 40 mm for the letterhead)
     */
    public static function write(string $path, array $blocks, ?string $footer = null, int $top = 1134): void
    {
        $body = '';
        foreach ($blocks as $b) {
            if ($b['type'] === 'table') {
                $body .= self::table($b['rows'] ?? [], $b['widths'] ?? [], $b['highlight'] ?? []);

                continue;
            }
            if ($b['type'] === 'fields') {
                $body .= self::fieldTable($b['fields'] ?? []);

                continue;
            }
            if ($b['type'] === 'signs') {
                $body .= self::signTable($b['signs'] ?? []);

                continue;
            }
            $text = self::esc($b['text'] ?? '');
            $body .= match ($b['type']) {
                'title' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'heading' => '<w:p><w:pPr><w:spacing w:before="240"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="24"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'field' => '<w:p><w:r><w:t xml:space="preserve">'.$text.': </w:t></w:r><w:r><w:t xml:space="preserve">{{'.self::esc($b['key'] ?? '').'}}</w:t></w:r></w:p>',
                'note' => '<w:p><w:r><w:rPr><w:i/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'para' => '<w:p><w:r><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'section' => '<w:p><w:pPr><w:keepNext/><w:shd w:val="clear" w:color="auto" w:fill="1F2A44"/><w:spacing w:before="280" w:after="80"/><w:ind w:left="60"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
            };
        }
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body>'.$body
            .'<w:sectPr>'.($footer !== null ? '<w:footerReference w:type="default" r:id="rIdFooter1"/>' : '').'<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="'.$top.'" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not write '.$path);
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .($footer !== null ? '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>' : '')
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/document.xml', $document);
        // One house style: Calibri 10 pt, a little space after each line.
        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults>'
            .'<w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri" w:eastAsia="Calibri"/><w:color w:val="1B1D29"/><w:sz w:val="20"/><w:szCs w:val="20"/><w:lang w:val="en-ZA"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="60" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .($footer !== null ? '<Relationship Id="rIdFooter1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>' : '')
            .'</Relationships>');
        if ($footer !== null) {
            $zip->addFromString('word/footer1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:pPr><w:jc w:val="center"/></w:pPr>'
                .'<w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:t xml:space="preserve">'.self::esc($footer).'</w:t></w:r></w:p></w:ftr>');
        }
        $zip->close();
    }

    /**
     * @param  list<list<string>>  $rows  the first row is the header
     * @param  list<int>  $widths
     * @param  list<int>  $highlight  row indexes shaded yellow (e.g. the moderation sample)
     */
    private static function table(array $rows, array $widths, array $highlight): string
    {
        $border = '<w:tblBorders>'.implode('', array_map(fn (string $e) => "<w:{$e} w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"808080\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders>';
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/>'.$border.'<w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr>';
        if ($widths !== []) {
            $xml .= '<w:tblGrid>'.implode('', array_map(fn (int $w) => '<w:gridCol w:w="'.$w.'"/>', $widths)).'</w:tblGrid>';
        }
        foreach ($rows as $i => $row) {
            $xml .= '<w:tr>'.($i === 0 ? '<w:trPr><w:tblHeader/></w:trPr>' : '');
            foreach ($row as $c => $cell) {
                $fill = $i === 0 ? 'D9E2F3' : (in_array($i, $highlight, true) ? 'FFF2CC' : null);
                $xml .= '<w:tc><w:tcPr>'.(isset($widths[$c]) ? '<w:tcW w:w="'.$widths[$c].'" w:type="dxa"/>' : '').($fill !== null ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$fill.'"/>' : '').'</w:tcPr>'
                    .'<w:p><w:r><w:rPr>'.($i === 0 ? '<w:b/>' : '').'<w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.self::esc($cell).'</w:t></w:r></w:p></w:tc>';
            }
            $xml .= '</w:tr>';
        }

        return $xml.'</w:tbl><w:p/>';
    }

    /** @param list<array{0: string, 1: string}> $fields label and dictionary key, one row each */
    private static function fieldTable(array $fields): string
    {
        $border = self::borders('C9CDD9');
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/>'.$border.'<w:tblCellMar><w:top w:w="50" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="50" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="3400"/><w:gridCol w:w="6238"/></w:tblGrid>';
        foreach ($fields as [$label, $key]) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                .'<w:tc><w:tcPr><w:tcW w:w="3400" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F1F3F8"/></w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val="4A4E60"/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.self::esc($label).'</w:t></w:r></w:p></w:tc>'
                .'<w:tc><w:tcPr><w:tcW w:w="6238" w:type="dxa"/></w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:t xml:space="preserve">{{'.self::esc($key).'}}</w:t></w:r></w:p></w:tc></w:tr>';
        }

        return $xml.'</w:tbl>';
    }

    /** @param list<string> $signs who signs (learner, employer, provider, …): role, signature and date per row */
    private static function signTable(array $signs): string
    {
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/>'.self::borders('C9CDD9').'<w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="60" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="2400"/><w:gridCol w:w="4838"/><w:gridCol w:w="2400"/></w:tblGrid>';
        $cell = fn (string $text, int $w, bool $head, string $fill = '') => '<w:tc><w:tcPr><w:tcW w:w="'.$w.'" w:type="dxa"/>'.($fill !== '' ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$fill.'"/>' : '').'<w:vAlign w:val="center"/></w:tcPr>'
            .'<w:p><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:rPr>'.($head ? '<w:b/><w:sz w:val="18"/>' : '').'</w:rPr><w:t xml:space="preserve">'.self::esc($text).'</w:t></w:r></w:p></w:tc>';
        $xml .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>'.$cell('Signed by', 2400, true, 'E4E7F0').$cell('Signature', 4838, true, 'E4E7F0').$cell('Date', 2400, true, 'E4E7F0').'</w:tr>';
        foreach ($signs as $who) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val="760"/></w:trPr>'.$cell(ucfirst($who), 2400, true, 'F1F3F8').$cell('{{sign.'.$who.'}}', 4838, false).$cell('{{date.'.$who.'_signed}}', 2400, false).'</w:tr>';
        }

        return $xml.'</w:tbl>';
    }

    private static function borders(string $colour): string
    {
        return '<w:tblBorders>'.implode('', array_map(fn (string $e) => "<w:{$e} w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"{$colour}\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders>';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
