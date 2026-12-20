<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 20 Dec 2026 (Srini): an applicant may add a CV (optional), stored encrypted like the ID. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $t): void {
            $t->string('cv_path', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $t): void {
            $t->dropColumn('cv_path');
        });
    }
};
