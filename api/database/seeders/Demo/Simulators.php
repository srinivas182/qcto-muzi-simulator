<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Every programme's demo simulators (Sprint C1), in one place for the seeder and the tests. Each programme lists
 * its scenarios and the ones that are practical tasks (real-job runs that land in the assessor's queue).
 *
 * Technical Support's demo content lives in DemoSeeder (Sprint 4), with an expert review on record.
 */
final class Simulators
{
    /** @return array<string, array{scenarios: list<array<string, mixed>>, tasks: list<array{0: string, 1: string, 2: string}>}> */
    public static function all(): array
    {
        return [...self::benches(), ...DeskScenarios::all()];
    }

    /** @return array<string, array{scenarios: list<array<string, mixed>>, tasks: list<array{0: string, 1: string, 2: string}>}> */
    private static function benches(): array
    {
        return [
            'cellphone-repair' => ['scenarios' => CellphoneRepairScenarios::ALL, 'tasks' => [['CPR-P01', 'Replace a cracked screen', 'CPR-S03'], ['CPR-P02', 'Remove a swollen battery safely', 'CPR-S04']]],
            'systems-support' => ['scenarios' => SystemsSupportScenarios::ALL, 'tasks' => SystemsSupportScenarios::TASKS],
            'laptop-pc-repair' => ['scenarios' => LaptopRepairScenarios::ALL, 'tasks' => LaptopRepairScenarios::TASKS],
            'robotics' => ['scenarios' => RoboticsScenarios::ALL, 'tasks' => RoboticsScenarios::TASKS],
            'drone-piloting-repairs' => ['scenarios' => DroneScenarios::ALL, 'tasks' => DroneScenarios::TASKS],
        ];
    }
}
