<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Srini, 20 Dec 2026: fill every programme's unit standards from its curriculum, even when a level or credits is missing (flagged, not blocking). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_standards', function (Blueprint $t): void {
            $t->unsignedSmallInteger('nqf_level')->nullable()->change();
            $t->unsignedSmallInteger('credits')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('unit_standards', function (Blueprint $t): void {
            $t->unsignedSmallInteger('nqf_level')->nullable(false)->change();
            $t->unsignedSmallInteger('credits')->nullable(false)->change();
        });
    }
};
