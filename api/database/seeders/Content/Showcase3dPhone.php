<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/** R1: the showcase 3D jobs for one programme (see Showcase3d). */
final class Showcase3dPhone
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return Showcase3d::cellphone();
    }
}
