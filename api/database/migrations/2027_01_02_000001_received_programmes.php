<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 14 Dec 2026 (Srini): Muzi sent 8 programmes. Only these stay active; the others are paused (nothing deleted, HQ can
 * resume any of them). The 4 that were not in the guide are added, empty until their curricula are imported.
 * Runs only where the catalogue exists (a fresh database gets its programmes from the guide import later).
 */
return new class extends Migration
{
    private const PAUSE = ['systems-development', 'business-process-outsourcing', 'robotics', 'data-analytics', 'cellphone-repair',
        'laptop-pc-repair', 'drone-piloting-repairs', 'end-user-computing-intermediate', 'end-user-computing-advanced'];

    private const ADD = [
        ['cpp-programmer', 'CPP', 'C++ Programmer'],
        ['javascript-programmer', 'JSP', 'JavaScript Programmer'],
        ['python-programmer', 'PYP', 'Python Programmer'],
        ['spatial-data-scientist', 'SIDS', 'Spatial Intelligence Data Scientist'],
    ];

    public function up(): void
    {
        if (! DB::table('programmes')->where('code', 'technical-support')->exists()) {
            return;
        }
        DB::table('programmes')->whereIn('code', self::PAUSE)->update(['status' => 'paused', 'updated_at' => now()]);
        $position = (int) DB::table('programmes')->max('position');
        foreach (self::ADD as [$code, $prefix, $title]) {
            if (DB::table('programmes')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('programmes')->insert(['id' => (string) Str::uuid7(), 'code' => $code, 'prefix' => $prefix, 'title' => $title,
                'family' => 'Services SETA: ICT and business services', 'position' => ++$position, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now()]);
        }
        cache()->forget('programmes:published:list');
    }

    public function down(): void
    {
        DB::table('programmes')->whereIn('code', self::PAUSE)->update(['status' => 'active']);
    }
};
