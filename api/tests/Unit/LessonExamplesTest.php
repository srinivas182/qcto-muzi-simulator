<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Learning\LessonContent;
use Tests\TestCase;

/** SL-3: a key point can carry an example (what to say or do); examples translate like the points. */
final class LessonExamplesTest extends TestCase
{
    public function test_key_points_keep_one_example_each_and_drop_empty_examples(): void
    {
        [$blocks, $problems] = LessonContent::clean([
            ['id' => 'k1', 'type' => 'keypoints', 'items' => ['Say what was wrong', 'Say what you did'], 'examples' => ['“A small part was loose.”', '“I pushed it back in.”', 'extra']],
            ['id' => 'k2', 'type' => 'keypoints', 'items' => ['A point'], 'examples' => ['  ']],
        ]);
        $this->assertSame([], $problems);
        $this->assertSame(['“A small part was loose.”', '“I pushed it back in.”'], $blocks[0]['examples']);
        $this->assertArrayNotHasKey('examples', $blocks[1]);
        $this->assertContains('examples', LessonContent::TEXT_FIELDS['keypoints']);
        $id = $blocks[0]['id'];
        $i18n = LessonContent::cleanI18n(['zu' => [$id => ['examples' => ['“Ingxenye encane ibixegekile.”', '“Ngiyibuyisele.”']]]], $blocks);
        $this->assertSame(['“Ingxenye encane ibixegekile.”', '“Ngiyibuyisele.”'], $i18n['zu'][$id]['examples']);
    }
}
