<?php

declare(strict_types=1);

namespace Tests\Unit\Programmes;

use App\Programmes\ModulePackParser;
use PHPUnit\Framework\TestCase;

/** P1b: QCTO skills-programme structure read word for word (synthetic text in the curricula's layout). */
final class ModulePackParserTest extends TestCase
{
    private const CURRICULUM = <<<'TXT'
        Contents
             1. 900221-000-00-KM-03, Principles of Programming with Python, NQF Level 4, Credits 4 .................. 18
             2. 900221-000-00-PM-03, Program with Python, NQF Level 4, Credits 6 ........................................ 36
             3. 900219-000-00-PM-04, Projects with JavaScript, NQF Level 4,
                Credits 12

        1. Skills Programme Purpose

        Implement solutions to solve real-life problems with Python.

        1.3 Associated Occupations

        Software Developer

        3.2.1. KM-03-KT01 :          Making decisions in Python                                                    30%
               •    KT0101    if statements
               •    KT0102    Nested if statements and the
                              ternary operator
               •    IAC0101   Definitions of decision statements are stated
        3.2.2. KM-03-KT02 :          Operators                                                                     70%
               •    KT0201    Arithmetic operators

        1.2.1. PM-03-PS01 :          Create decisions in Python
               •    PA0101    Create decisions in Python using IF...ELSE statement.
               •    PA0102    Use ELIF to check for multiple expressions.
               •    IAC0101   Expected results with Python loops are achieved
        4.2.1. PM-04-PS01      :     JavaScript exercises may be conducted at the end of the skills
                                     programme or integrated into learning
               •    PM0101         Write a Hello World programme using JavaScript (exercise)
        Page 3 of 9
        TXT;

    public function test_it_reads_modules_topics_elements_activities_and_criteria_with_their_codes(): void
    {
        $r = (new ModulePackParser)->parse(self::CURRICULUM);

        $this->assertSame(['KM-03', 'PM-03', 'PM-04'], array_column($r['modules'], 'code'));
        $this->assertSame([4, 6, 12], array_column($r['modules'], 'credits'));
        $this->assertSame(22, $r['credits']); // the modules add up to the programme
        $this->assertSame('900219-000-00-PM-04', $r['modules'][2]['qcto_code']);
        $this->assertStringStartsWith('Implement solutions', $r['purpose']);
        $this->assertSame(['Software Developer'], $r['occupations']);

        [$km, $pm, $js] = $r['modules'];
        $this->assertSame(['Making decisions in Python', 'Operators'], array_column($km['topics'], 'title'));
        $this->assertSame([30, 70], array_column($km['topics'], 'weight'));
        $this->assertSame('Nested if statements and the ternary operator', $km['topics'][0]['elements'][1]['text']); // a wrapped line
        $this->assertSame('IAC0101', $km['topics'][0]['criteria'][0]['code']);

        $this->assertSame('Create decisions in Python', $pm['skills'][0]['title']);
        $this->assertSame(['PA0101', 'PA0102'], array_column($pm['skills'][0]['activities'], 'code'));
        $this->assertSame('Create decisions in Python using IF...ELSE statement.', $pm['skills'][0]['activities'][0]['text']);
        $this->assertSame('Expected results with Python loops are achieved', $pm['skills'][0]['criteria'][0]['text']);

        $this->assertStringEndsWith('programme or integrated into learning', $js['skills'][0]['title']);
        $this->assertSame('PM0101', $js['skills'][0]['activities'][0]['code']); // kept as written
    }

    public function test_modules_the_curriculum_does_not_detail_are_read_from_their_own_documents(): void
    {
        $guide = "210604-KM-01, Computer Theory, NQF Level 5, Credits 16\n\nKM-01-KT01: Theory and Principles of a Computer (25%)\n1.  IAC0101 Explain the basic functioning of a computer\n";
        $practical = "210604-PM-01, Capture Geospatial Data, NQF Level 5, Credits 15\n-   PM-01-PS01: Plan and Prepare for Field Operations\n-   PA0101 Interpret and obtain information from a plan\n";
        $r = (new ModulePackParser)->parse('A programme document without module codes.', ['KM-01' => [$guide], 'PM-01' => [$practical]]);

        $this->assertSame(['Computer Theory', 'Capture Geospatial Data'], array_column($r['modules'], 'title'));
        $this->assertSame(31, $r['credits']);
        $this->assertSame(25, $r['modules'][0]['topics'][0]['weight']);
        $this->assertSame('Explain the basic functioning of a computer', $r['modules'][0]['topics'][0]['criteria'][0]['text']);
        $this->assertSame('Interpret and obtain information from a plan', $r['modules'][1]['skills'][0]['activities'][0]['text']);
    }
}
