<?php

declare(strict_types=1);

namespace Tests\Unit\Programmes;

use App\Programmes\UnitStandardParser;
use PHPUnit\Framework\TestCase;

/**
 * SS-1: a unit-standard module pack (Systems Support, SAQA 48573) read word for word. The layouts below copy the shape
 * of the real learner guides (`pdftotext -layout`): titles that wrap above and below their ID, IDs with two numbers,
 * and an alignment matrix whose cells wrap into the section column.
 */
final class UnitStandardParserTest extends TestCase
{
    private const TABLE = <<<'TXT'
                                          48573
                         National Certificate
          Systems Support NQF Level 5
Module 5 - Network Design, Installation and
           Administration
                               Learner Guide

  | Qualification: NC Systems Support NQF Level 5 | Doc Type: Learner Guide | Doc Code: LG/05/2026 |
     Unit Standards
ID          Title                                                                                 NQF Level              Credits
            Design a local area computer network for a
114075                                                                                                    5                5
            departmental office environment.
120379/10135 Work as a project team member.                                                       4                8
                  Demonstrate an understanding of estimating a unit of
114059                                                                                                5                 5
                  work and the implications of late delivery.
114058               Demonstrate an understanding of the concepts of                                       5                  7
                     Multi-User computer Operating systems
114054      Administer a local area computer network.                                                     5                7
                                               Total Credits                                                               32
TXT;

    public function test_unit_standards_are_read_with_their_wrapped_titles(): void
    {
        $this->assertSame([
            ['id' => '114075', 'title' => 'Design a local area computer network for a departmental office environment', 'nqf_level' => 5, 'credits' => 5],
            ['id' => '120379/10135', 'title' => 'Work as a project team member', 'nqf_level' => 4, 'credits' => 8],
            ['id' => '114059', 'title' => 'Demonstrate an understanding of estimating a unit of work and the implications of late delivery', 'nqf_level' => 5, 'credits' => 5],
            ['id' => '114058', 'title' => 'Demonstrate an understanding of the concepts of Multi-User computer Operating systems', 'nqf_level' => 5, 'credits' => 7],
            ['id' => '114054', 'title' => 'Administer a local area computer network', 'nqf_level' => 5, 'credits' => 7],
        ], (new UnitStandardParser)->standards(self::TABLE));
    }

    public function test_the_alignment_matrix_keeps_each_word_in_its_column(): void
    {
        // Word positions as pdftotext -bbox-layout gives them: the section column starts at x=404.
        $w = fn (float $x, float $y, string $t) => "<word xMin=\"{$x}\" yMin=\"{$y}\" xMax=\"".($x + 20).'" yMax="'.($y + 10)."\">{$t}</word>";
        $line = fn (float $y, array $words) => implode('', array_map(fn ($p) => $w($p[0], $y, $p[1]), $words));
        $page = '<page width="595" height="842">'
            .$line(224, [[72, 'Alignment'], [134, 'Matrix']])
            .$line(249, [[56, 'Unit'], [83, 'Standard'], [155, 'Learning'], [209, 'Outcome'], [404, 'Section']])
            .$line(263, [[56, '114050'], [157, '1.'], [171, 'Describe'], [227, 'business'], [374, 'and'], [404, 'Section'], [443, 'A'], [452, '-'], [459, 'Principles']])
            .$line(277, [[171, 'operations,'], [317, 'including'], [372, 'how'], [404, 'Business'], [451, 'and']])
            .$line(292, [[157, '2.'], [171, 'Explain'], [227, 'systems'], [404, 'Technology.']])
            .$line(306, [[118, '|'], [129, 'Qualification:'], [178, 'NC']])
            .'</page><page width="595" height="842">'
            .$line(73, [[56, 'Unit'], [83, 'Standard'], [171, 'Learning'], [225, 'Outcome'], [404, 'Chapter']])
            .$line(89, [[56, '114055'], [157, '1.'], [171, 'Define'], [220, 'ethics'], [404, 'Chapter'], [446, '2']])
            .$line(110, [[72, 'Table'], [111, 'of'], [126, 'Contents']])
            .$line(130, [[56, '114055'], [157, '2.'], [171, 'Never'], [220, 'read']])
            .'</page>';
        $this->assertSame([
            '114050' => ['Describe business and operations, including how', 'Explain systems'],
            '114055' => ['Define ethics'],
        ], (new UnitStandardParser)->outcomes($page, ['114050', '114055']));
    }

    public function test_a_module_reads_its_qualification_title_and_credits(): void
    {
        $r = (new UnitStandardParser)->parse([5 => ['text' => self::TABLE, 'bbox' => null]]);
        $this->assertSame(['48573', 'NC Systems Support NQF Level 5', 5, 32], [$r['saqa_id'], $r['title'], $r['nqf_level'], $r['credits']]);
        $this->assertSame('Network Design, Installation and Administration', $r['modules'][0]['title']);
        $this->assertSame([], $r['modules'][0]['standards'][0]['outcomes']);
    }
}
