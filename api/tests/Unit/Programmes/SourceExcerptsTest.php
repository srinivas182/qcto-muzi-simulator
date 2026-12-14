<?php

declare(strict_types=1);

namespace Tests\Unit\Programmes;

use App\Programmes\SourceExcerpts;
use PHPUnit\Framework\TestCase;

/** SS-2: where an outcome is taught in a module pack, and which paragraphs of a guide count as teaching. */
final class SourceExcerptsTest extends TestCase
{
    public function test_outcome_codes_point_at_their_module_and_anchor(): void
    {
        $this->assertSame(['module' => 'M05', 'anchors' => ['114075']], SourceExcerpts::locate('SS-M05-114075-LO2'));
        $this->assertSame(['module' => 'M03', 'anchors' => ['120379']], SourceExcerpts::locate('SS-M03-120379'));
        $this->assertSame(['module' => 'KM-03', 'anchors' => ['KT01']], SourceExcerpts::locate('PYP-KM03-KT01'));
        $this->assertSame(['module' => 'PM-02', 'anchors' => ['PA0301']], SourceExcerpts::locate('PYP-PM02-PA0301'));
        $this->assertSame(['module' => null, 'anchors' => []], SourceExcerpts::locate('TS-2.2'));
    }

    public function test_paragraphs_drop_page_headers_contents_lines_and_fragments(): void
    {
        $text = "| Qualification: NC Systems Support | Doc Code: LG/05/2026 |\nIntroduction to the network design process for an office ...... 12\n\n"
            ."A network designer first meets the users, lists what each department needs and counts the devices that will connect.\n\nToo short.";
        $this->assertSame(['A network designer first meets the users, lists what each department needs and counts the devices that will connect.'], SourceExcerpts::paragraphs($text));
    }
}
