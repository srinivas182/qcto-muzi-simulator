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
 */
final class DocxWriter
{
    /**
     * @param  list<array{type: 'title'|'heading'|'field'|'note'|'para'|'table', text?: string, key?: string, rows?: list<list<string>>, widths?: list<int>, highlight?: list<int>}>  $blocks
     */
    public static function write(string $path, array $blocks, ?string $footer = null): void
    {
        $body = '';
        foreach ($blocks as $b) {
            if ($b['type'] === 'table') {
                $body .= self::table($b['rows'] ?? [], $b['widths'] ?? [], $b['highlight'] ?? []);

                continue;
            }
            $text = self::esc($b['text'] ?? '');
            $body .= match ($b['type']) {
                'title' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'heading' => '<w:p><w:pPr><w:spacing w:before="240"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="24"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'field' => '<w:p><w:r><w:t xml:space="preserve">'.$text.': </w:t></w:r><w:r><w:t xml:space="preserve">{{'.self::esc($b['key'] ?? '').'}}</w:t></w:r></w:p>',
                'note' => '<w:p><w:r><w:rPr><w:i/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'para' => '<w:p><w:r><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
            };
        }
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body>'.$body
            .'<w:sectPr>'.($footer !== null ? '<w:footerReference w:type="default" r:id="rIdFooter1"/>' : '').'<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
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
            .($footer !== null ? '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>' : '')
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/document.xml', $document);
        if ($footer !== null) {
            $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rIdFooter1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>'
                .'</Relationships>');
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

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
