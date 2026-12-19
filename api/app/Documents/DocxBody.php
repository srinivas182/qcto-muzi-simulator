<?php

declare(strict_types=1);

namespace App\Documents;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * U7-1b: the paragraphs of a Word file's main text, in order (table cells included), for finding fields and
 * filling them. A paragraph that is filled has its text joined into its first run, so a placeholder or a line of
 * underscores split across runs by Word is still found.
 */
final class DocxBody
{
    public const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private DOMDocument $dom;

    private DOMXPath $xpath;

    /** @var list<DOMElement> */
    private array $paragraphs;

    public function __construct(private readonly string $path)
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open the Word file.');
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $this->dom = new DOMDocument;
        $this->dom->preserveWhiteSpace = true;
        if (! @$this->dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('The Word file is damaged.');
        }
        $this->xpath = new DOMXPath($this->dom);
        $this->xpath->registerNamespace('w', self::W);
        $this->paragraphs = [];
        foreach ($this->xpath->query('//w:body//w:p') ?: [] as $p) {
            if ($p instanceof DOMElement) {
                $this->paragraphs[] = $p;
            }
        }
    }

    /** @return list<DOMElement> */
    public function paragraphs(): array
    {
        return $this->paragraphs;
    }

    public function text(int $i): string
    {
        $out = '';
        foreach ($this->nodes('.//w:t|.//w:tab', $this->paragraphs[$i]) as $n) {
            $out .= $n->localName === 'tab' ? "\t" : $n->textContent;
        }

        return $out;
    }

    /** The table cell a paragraph is in, as [cell element, index of its paragraph], or null. */
    public function cellOf(int $i): ?DOMElement
    {
        $node = $this->paragraphs[$i]->parentNode;

        return $node instanceof DOMElement && $node->localName === 'tc' ? $node : null;
    }

    /** The index of the first paragraph of the next cell in the same row, if that cell is empty. */
    public function emptyNextCell(int $i): ?int
    {
        $cell = $this->cellOf($i);
        if ($cell === null) {
            return null;
        }
        $next = $cell->nextSibling;
        while ($next !== null && ! ($next instanceof DOMElement && $next->localName === 'tc')) {
            $next = $next->nextSibling;
        }
        if (! $next instanceof DOMElement || trim($next->textContent) !== '') {
            return null;
        }
        foreach ($this->paragraphs as $j => $p) {
            if ($p->parentNode === $next) {
                return $j;
            }
        }

        return null;
    }

    /**
     * SF-3d: register tables. A heading row (every cell filled, two or more cells) followed by two or more empty rows
     * (only a row number allowed in the first cell). Each row lists, per column, the index of its cell's first paragraph.
     *
     * @return list<array{t: int, headings: list<string>, rows: list<list<int|null>>, numbered: bool}>
     */
    public function grids(): array
    {
        $index = [];
        foreach ($this->paragraphs as $j => $p) {
            $index[spl_object_id($p)] = $j;
        }
        $out = [];
        foreach ($this->xpath->query('//w:body//w:tbl') ?: [] as $t => $tbl) {
            if (! $tbl instanceof DOMElement) {
                continue;
            }
            $rows = [];
            foreach ($this->nodes('./w:tr', $tbl) as $tr) {
                $cells = [];
                foreach ($this->nodes('./w:tc', $tr instanceof DOMElement ? $tr : $tbl) as $tc) {
                    $first = $this->nodes('./w:p', $tc instanceof DOMElement ? $tc : $tbl)[0] ?? null;
                    $cells[] = ['text' => trim($tc->textContent), 'p' => $first !== null ? ($index[spl_object_id($first)] ?? null) : null];
                }
                $rows[] = $cells;
            }
            foreach ($rows as $h => $head) {
                $n = count($head);
                if ($n < 2 || array_filter($head, fn (array $c) => $c['text'] === '') !== []) {
                    continue;
                }
                $empty = [];
                $numbered = false;
                for ($r = $h + 1; $r < count($rows) && count($rows[$r]) === $n; $r++) {
                    $texts = array_column($rows[$r], 'text');
                    $num = preg_match('/^\d{1,3}\.?$/', $texts[0]) === 1;
                    if (array_filter(array_slice($texts, $num ? 1 : 0), fn (string $x) => $x !== '') !== []) {
                        break;
                    }
                    $numbered = $numbered || $num;
                    $empty[] = array_column($rows[$r], 'p');
                }
                if (count($empty) >= 2) {
                    $out[] = ['t' => (int) $t, 'headings' => array_column($head, 'text'), 'rows' => $empty, 'numbered' => $numbered];
                    break;
                }
            }
        }

        return $out;
    }

    /** Whether the paragraph looks like a heading (bold or a heading style, short, no colon). */
    public function isHeading(int $i): bool
    {
        $t = trim($this->text($i));
        if ($t === '' || mb_strlen($t) > 80 || str_contains($t, ':') || str_contains($t, '___')) {
            return false;
        }
        $style = $this->nodes('./w:pPr/w:pStyle/@w:val', $this->paragraphs[$i])[0]->nodeValue ?? '';
        $bold = $this->nodes('.//w:rPr/w:b', $this->paragraphs[$i]) !== [];

        return $bold || stripos($style, 'heading') !== false || stripos($style, 'title') !== false;
    }

    /** Replace the whole text of a paragraph, keeping the formatting of its first run. */
    public function setText(int $i, string $text): void
    {
        $p = $this->paragraphs[$i];
        $texts = $this->nodes('.//w:t', $p);
        $first = $texts[0] ?? null;
        if ($first instanceof DOMElement) {
            foreach ([...$this->nodes('.//w:tab', $p), ...array_slice($texts, 1)] as $node) {
                $node->parentNode?->removeChild($node);
            }
        } else {
            $run = $this->dom->createElementNS(self::W, 'w:r');
            $first = $this->dom->createElementNS(self::W, 'w:t');
            $run->appendChild($first);
            $p->appendChild($run);
        }
        $first->setAttribute('xml:space', 'preserve');
        $first->textContent = $text;
    }

    /** @return list<\DOMNode> */
    private function nodes(string $query, DOMElement $context): array
    {
        $list = $this->xpath->query($query, $context);
        $out = [];
        if ($list !== false) {
            foreach ($list as $n) {
                $out[] = $n;
            }
        }

        return $out;
    }

    /** Write the changed text into a copy of the file. */
    public function saveTo(string $target): void
    {
        if (! copy($this->path, $target)) {
            throw new RuntimeException('Cannot write the Word file.');
        }
        $zip = new ZipArchive;
        $zip->open($target);
        $zip->addFromString('word/document.xml', (string) $this->dom->saveXML());
        $zip->close();
    }
}
