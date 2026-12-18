<?php

declare(strict_types=1);

namespace App\Documents;

use RuntimeException;
use ZipArchive;

/**
 * U7-1a: writes a plain Word file (title, headings, "Label: {{field}}" lines and notes). Used for the starter
 * templates; the official forms HQ uploads replace them. Kept tiny on purpose: no styles beyond bold and size.
 */
final class DocxWriter
{
    /**
     * @param  list<array{type: 'title'|'heading'|'field'|'note', text: string, key?: string}>  $blocks
     */
    public static function write(string $path, array $blocks): void
    {
        $body = '';
        foreach ($blocks as $b) {
            $text = self::esc($b['text']);
            $body .= match ($b['type']) {
                'title' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'heading' => '<w:p><w:pPr><w:spacing w:before="240"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="24"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
                'field' => '<w:p><w:r><w:t xml:space="preserve">'.$text.': </w:t></w:r><w:r><w:t xml:space="preserve">{{'.self::esc($b['key'] ?? '').'}}</w:t></w:r></w:p>',
                'note' => '<w:p><w:r><w:rPr><w:i/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>',
            };
        }
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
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
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->close();
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
